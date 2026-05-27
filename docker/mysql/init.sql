-- =============================================================================
-- Email Sequence — MySQL Schema
-- Derived from domain model: Sequence, SequenceEmail, SequenceStep, User, Contact
-- DelayPolicy, CampaignPolicy, SequenceLifecycle, CallbackHandler,
-- DeliveryScheduler, domain events.
-- =============================================================================
-- DROP DATABASE IF EXISTS sequence_dev;
CREATE DATABASE IF NOT EXISTS sequence_dev;
USE sequence_dev;

SET NAMES utf8mb4;
SET time_zone = '+00:00';


-- =============================================================================
-- 1. sequences
--    Aggregate root. Mirrors Sequence entity + OwnerTrait + UserTrait.
--    Status machine: draft → active ⇄ paused → archived  (terminal = archived).
-- =============================================================================
CREATE TABLE sequences (
    id               BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    user_id          BIGINT UNSIGNED  NOT NULL          COMMENT 'UserTrait — creator / owner of the sequence',
    owner_id         BIGINT UNSIGNED      NULL          COMMENT 'OwnerTrait — organisation / team owner, nullable',

    -- core fields
    name             VARCHAR(100)     NOT NULL          COMMENT 'Truncated to 100 chars by Sequence::rename()',
    description      TEXT                 NULL,
    share            VARCHAR(50)          NULL          COMMENT 'Sharing token or visibility flag',

    -- sender block (updated atomically via Sequence::updateSender)
    sender_email     VARCHAR(255)         NULL,
    sender_name      VARCHAR(255)         NULL,
    reply_to_email   VARCHAR(255)         NULL,

    -- scoring (Sequence::updateScoring)
    score_open       INT                  NULL          COMMENT 'Points awarded when a contact opens an email',
    score_click      INT                  NULL          COMMENT 'Points awarded on link click',

    -- lifecycle (SequenceLifecycle / SequenceStatus)
    status           ENUM(
                         'draft',       -- initial state
                         'active',      -- running, accepts deliveries
                         'paused',      -- halted, resumable
                         'archived'     -- terminal, immutable
                     ) NOT NULL DEFAULT 'draft',

    created_at       TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP
                                               ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    INDEX idx_seq_user   (user_id),
    INDEX idx_seq_owner  (owner_id),
    INDEX idx_seq_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =============================================================================
-- 2. sequence_steps
--    Maps to SequenceStep entity + embedded DelayPolicy value object.
--    Owns the scheduling logic: orderId keeps the send order; delayPolicy
--    determines *when* relative to the previous step.
--    One step per position inside a sequence (UNIQUE on sequence_id + order_id).
-- =============================================================================
CREATE TABLE sequence_steps (
    id               BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    sequence_id      BIGINT UNSIGNED  NOT NULL,

    -- SequenceStep::reorder() — contiguous 1-based, validated by CampaignPolicy::assertValidOrdering()
    order_id         SMALLINT UNSIGNED NOT NULL          COMMENT '1-based position, no gaps enforced by CampaignPolicy',

    -- DelayPolicy value object (delayValue + delayType)
    delay_value      SMALLINT UNSIGNED NOT NULL          COMMENT 'Numeric magnitude of the delay',
    delay_type       ENUM('day','hour') NOT NULL         COMMENT 'Unit for delay_value',

    -- Optional sending constraints inside DelayPolicy
    sending_hour     CHAR(5)              NULL           COMMENT 'HH:MM — pin delivery to exact time (SendingHour VO)',
    sending_days     JSON                 NULL           COMMENT 'ISO weekday ints [1=Mon … 7=Sun] (ValidDays VO)',

    -- SequenceStep field — optional window label / cron expression
    sending_window   VARCHAR(100)         NULL           COMMENT 'Named window e.g. "business_hours"',

    created_at       TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP
                                               ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_step_order (sequence_id, order_id),       -- CampaignPolicy::assertValidOrdering
    INDEX idx_step_sequence (sequence_id),
    CONSTRAINT fk_step_sequence
        FOREIGN KEY (sequence_id) REFERENCES sequences (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =============================================================================
-- 3. sequence_emails
--    Maps to SequenceEmail entity.
--    Holds content + own DelayPolicy flat fields (legacy; kept for backward
--    compat per hasSendingHour / hasSendingDays comments in SequenceEmail.php).
--    step_id → sequence_steps links to the rich scheduling model.
-- =============================================================================
CREATE TABLE sequence_emails (
    id               BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    sequence_id      BIGINT UNSIGNED  NOT NULL,
    step_id          BIGINT UNSIGNED  NOT NULL,
    user_id          BIGINT UNSIGNED  NOT NULL,

    -- content block (SequenceEmail::updateContent resets status to draft)
    subject          VARCHAR(998)         NULL           COMMENT 'RFC 2822 max; CannotPublishWithoutSubjectException if empty on publish',
    content          LONGTEXT             NULL           COMMENT 'CannotPublishWithoutContentException if empty on publish',
    content_editor   VARCHAR(30)          NULL           COMMENT 'drag-drop | html | markdown etc.',

    -- publish lifecycle (SequenceEmail::publish / revertToDraft)
    status           ENUM('draft','published') NOT NULL DEFAULT 'draft',

    -- orderId — display position within the sequence email list
    order_id         SMALLINT UNSIGNED    NULL,

    -- ─────────────────────────────────────────────────────────────────────────

    created_at       TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP
                                               ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    INDEX idx_seqemail_sequence (sequence_id),
    INDEX idx_seqemail_step     (step_id),
    INDEX idx_seqemail_status   (status),
    CONSTRAINT fk_seqemail_sequence
        FOREIGN KEY (sequence_id) REFERENCES sequences (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_seqemail_step
        FOREIGN KEY (step_id) REFERENCES sequence_steps (id)
        ON DELETE RESTRICT          -- can't delete a step while there's a email
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =============================================================================
-- 4. sequence_contacts
--    Enrollment junction: which contacts are inside which sequence and at what
--    step. Supports DeliveryScheduler::unsubscribe() and ::cancel() semantics.
-- =============================================================================
CREATE TABLE sequence_contacts (
    id               BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    sequence_id      BIGINT UNSIGNED  NOT NULL,
    contact_id       BIGINT UNSIGNED  NOT NULL,

    -- current position in the sequence (NULL = not yet started)
    current_step_id  BIGINT UNSIGNED      NULL,

    -- enrollment lifecycle
    status           ENUM(
                         'active',        -- receiving emails
                         'paused',        -- DeliveryScheduler::cancel hold
                         'completed',     -- walked all steps
                         'unsubscribed',  -- CallbackHandler::onUnsubscribe
                         'bounced'        -- hard-bounced, removed from flow
                     ) NOT NULL DEFAULT 'active',

    enrolled_at      TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP
                                               ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_enrollment (sequence_id, contact_id),     -- one enrollment per contact
    INDEX idx_sc_contact      (contact_id),
    INDEX idx_sc_status       (status),
    INDEX idx_sc_current_step (current_step_id),
    CONSTRAINT fk_sc_sequence
        FOREIGN KEY (sequence_id) REFERENCES sequences (id)
        ON DELETE CASCADE,
    CONSTRAINT fk_sc_step
        FOREIGN KEY (current_step_id) REFERENCES sequence_steps (id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =============================================================================
-- 5. sequence_email_sent_log
--    Persisted projection of the SequenceEmailSent domain event.
--    provider_message_id is the idempotency / correlation key used by
--    CallbackHandler to match open/click/bounce callbacks back to a delivery.
-- =============================================================================
CREATE TABLE sequence_email_sent_log (
    id                   BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    sequence_email_id    BIGINT UNSIGNED  NOT NULL,
    contact_id           BIGINT UNSIGNED  NOT NULL,

    -- SequenceEmailSent.providerMessageId — external ESP message ID
    provider_message_id  VARCHAR(255)     NOT NULL  COMMENT 'ESP/provider unique message ID; causation_id for callbacks',
    to_email             VARCHAR(255)     NOT NULL,

    sent_at              TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_provider_msg    (provider_message_id),    -- guarantees idempotency on insert
    INDEX idx_esl_email           (sequence_email_id),
    INDEX idx_esl_contact         (contact_id),
    CONSTRAINT fk_esl_seqemail
        FOREIGN KEY (sequence_email_id) REFERENCES sequence_emails (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =============================================================================
-- 6. sequence_step_completed_log
--    Persisted projection of the SequenceStepCompleted domain event.
--    Idempotency key = (provider_message_id, callback_type) — same callback
--    delivered twice produces a duplicate-key error, which the handler ignores.
--    Mirrors the comment in SequenceStepCompleted.php exactly.
-- =============================================================================
CREATE TABLE sequence_step_completed_log (
    id                   BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    sequence_id          BIGINT UNSIGNED  NOT NULL,
    step_id              BIGINT UNSIGNED  NOT NULL,
    contact_id           BIGINT UNSIGNED  NOT NULL,

    -- SequenceStepCompleted.callbackType
    callback_type        ENUM(
                             'open',
                             'click',
                             'bounce_soft',
                             'bounce_hard'
                         ) NOT NULL,

    -- SequenceStepCompleted.providerMessageId
    provider_message_id  VARCHAR(255)     NOT NULL,

    completed_at         TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    -- Composite idempotency key — matches the comment in the domain event
    UNIQUE KEY uq_sscl_idempotency (provider_message_id, callback_type),
    INDEX idx_sscl_sequence  (sequence_id),
    INDEX idx_sscl_step      (step_id),
    INDEX idx_sscl_contact   (contact_id),
    CONSTRAINT fk_sscl_sequence
        FOREIGN KEY (sequence_id) REFERENCES sequences (id),
    CONSTRAINT fk_sscl_step
        FOREIGN KEY (step_id) REFERENCES sequence_steps (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =============================================================================
-- 7. sequence_contact_callbacks
--    Raw inbound callbacks from the ESP, one row per delivery event.
--    Maps to every method signature of CallbackHandler port:
--        onOpen, onClick, onBounceSoft, onBounceHard, onUnsubscribe.
--    provider_message_id links back to sequence_email_sent_log for correlation.
--    url is non-null only for click events.
-- =============================================================================
CREATE TABLE sequence_contact_callbacks (
    id                   BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    provider_message_id  VARCHAR(255)     NOT NULL  COMMENT 'FK-equivalent to sequence_email_sent_log.provider_message_id',
    contact_id           BIGINT UNSIGNED  NOT NULL,

    -- All five CallbackHandler methods represented as a single ENUM
    callback_type        ENUM(
                             'open',          -- onOpen()
                             'click',         -- onClick()
                             'bounce_soft',   -- onBounceSoft()
                             'bounce_hard',   -- onBounceHard()
                             'unsubscribe'    -- onUnsubscribe()
                         ) NOT NULL,

    -- onClick payload — NULL for every other callback type
    url                  VARCHAR(2048)        NULL  COMMENT 'Click target URL; NULL for non-click events',

    occurred_at          TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    -- Prevent duplicate delivery of the same webhook event
    UNIQUE KEY uq_callback (provider_message_id, callback_type),
    INDEX idx_cb_contact        (contact_id),
    INDEX idx_cb_provider_msg   (provider_message_id),
    INDEX idx_cb_type           (callback_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- =============================================================================
-- 8. domain_events  (optional outbox table)
--    Generic outbox for all DomainEvent subclasses (SequenceActivated,
--    SequencePaused, SequenceArchived, SequenceSenderUpdated,
--    SequenceEmailPublished, SequenceEmailRescheduled, SequenceEmailSent,
--    SequenceStepCompleted).
--    Published = 1 after the event bus acknowledges processing.
-- =============================================================================
CREATE TABLE domain_events (
    id               BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
    event_type       VARCHAR(120)     NOT NULL  COMMENT 'FQCN of the domain event class',
    aggregate_type   VARCHAR(60)      NOT NULL  COMMENT 'Sequence | SequenceEmail | SequenceStep',
    aggregate_id     BIGINT UNSIGNED      NULL  COMMENT 'Root aggregate ID; NULL for cross-aggregate events',
    payload          JSON             NOT NULL  COMMENT 'Full serialised event properties',
    published        TINYINT(1)       NOT NULL DEFAULT 0
                                               COMMENT '0 = pending outbox; 1 = dispatched to event bus',
    occurred_at      TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    published_at     TIMESTAMP            NULL,

    PRIMARY KEY (id),
    INDEX idx_de_unpublished  (published, occurred_at),   -- outbox worker query
    INDEX idx_de_aggregate    (aggregate_type, aggregate_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
--  9. OutBox pattern
-- =============================================================================
CREATE TABLE processed_events (
                                  idempotency_key VARCHAR(255) NOT NULL,
                                  occurred_at     TIMESTAMP    NOT NULL,
                                  processed_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
                                  PRIMARY KEY (idempotency_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
--  10. OutBox pattern - idempotency per-contact + analytics
-- =============================================================================
CREATE TABLE sequence_activation_log (
                                         event_id      CHAR(36)        NOT NULL  COMMENT 'SequenceActivated.eventId UUID',
                                         contact_id    BIGINT UNSIGNED NOT NULL,
                                         activated_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
                                         PRIMARY KEY (event_id, contact_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- =============================================================================
--  11. users
-- =============================================================================
CREATE TABLE users (
                       id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                       email      VARCHAR(255)    NOT NULL,
                       password   VARCHAR(255)    NOT NULL,
                       first_name VARCHAR(100)        NULL,
                       last_name  VARCHAR(100)        NULL,
                       created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
                       updated_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                       PRIMARY KEY (id),
                       UNIQUE KEY uq_user_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- =============================================================================
--  12. contacts
-- =============================================================================
CREATE TABLE contacts (
                          id               BIGINT UNSIGNED  NOT NULL AUTO_INCREMENT,
                          user_id          BIGINT UNSIGNED      NULL,
                          email            VARCHAR(255)     NOT NULL,
                          first_name       VARCHAR(100)         NULL,
                          last_name        VARCHAR(100)         NULL,
                          is_unsubscribed  TINYINT(1)       NOT NULL DEFAULT 0,
                          last_bounce_type ENUM('hard','soft','complaint') NULL,
                          score            INT              NOT NULL DEFAULT 0,
                          created_at       TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
                          updated_at       TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                          PRIMARY KEY (id),
                          UNIQUE KEY uq_contact_email (email),
                          INDEX idx_contact_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- =============================================================================
--  13. contact_sequence_scores (ContactScoreRepository)
-- -- UNIQUE KEY на (contact_id, sequence_id) — guarantees INSERT IGNORE idempotency
-- =============================================================================

CREATE TABLE contact_sequence_scores (
                                         id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                                         contact_id  BIGINT UNSIGNED NOT NULL,
                                         sequence_id BIGINT UNSIGNED NOT NULL,
                                         score_open  INT             NOT NULL DEFAULT 0,
                                         score_click INT             NOT NULL DEFAULT 0,
                                         PRIMARY KEY (id),
                                         UNIQUE KEY uq_contact_sequence (contact_id, sequence_id),
                                         INDEX idx_css_sequence (sequence_id),
                                         CONSTRAINT fk_css_contact  FOREIGN KEY (contact_id)  REFERENCES contacts (id)  ON DELETE CASCADE,
                                         CONSTRAINT fk_css_sequence FOREIGN KEY (sequence_id) REFERENCES sequences (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
