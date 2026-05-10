<?php

namespace App\Domain\Entity\EntityTrait;

use App\Domain\ValueObject\Permission;

trait PermissionTrait
{
    /**
     * @var Permission
     */
    protected $permission;

    /**
     * @return Permission
     */
    public function getPermission(): Permission
    {
        return $this->permission;
    }

    /**
     * @param Permission $permission
     */
    public function addPermission(Permission $permission): void
    {
        $this->permission = $permission;
    }

    /**
     * @return int
     */
    public function getPermissionValue(): int
    {
        return $this->permission->getValue();
    }

    /**
     * @return int
     */
    public function isReadable(): int
    {
        return Permission::READABLE === $this->permission->getValue() || Permission::ALTERABLE === $this->permission->getValue();
    }

    /**
     * @return int
     */
    public function isAlterable(): int
    {
        return Permission::ALTERABLE === $this->permission->getValue();
    }
}
