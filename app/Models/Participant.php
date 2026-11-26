<?php

namespace App\Models;

use Database\Factories\ParticipantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A person identified by their browser, known only by the nickname they chose.
 */
#[Fillable(['name'])]
#[Hidden(['remember_token'])]
class Participant extends Authenticatable
{
    /** @use HasFactory<ParticipantFactory> */
    use HasFactory;

    /**
     * Participants have no password; they are remembered by cookie only.
     */
    public function getAuthPassword(): string
    {
        return '';
    }
}
