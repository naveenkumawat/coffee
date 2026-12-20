<?php

namespace App\Enums;

enum SupportMessageVisibility: string
{
    case Public = 'public';
    case PrivateNote = 'private_note';
}
