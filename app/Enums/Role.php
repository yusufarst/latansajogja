<?php

namespace App\Enums;

/** The two roles of contracts/permissions.json. */
enum Role: string
{
    case Owner = 'owner';
    case Admin = 'admin';

    public function label(): string
    {
        return __('actions.roles.'.$this->value);
    }
}
