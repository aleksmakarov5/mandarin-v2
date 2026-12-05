<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MailMessage extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_read' => 'boolean', 'is_outgoing' => 'boolean', 'message_date' => 'datetime'];

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereIn('mail_account_id', MailAccount::visibleTo($user)->select('id'));
    }
}