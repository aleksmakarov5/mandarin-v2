<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MailAccount extends Model
{
    protected $fillable = ['our_company_id', 'name', 'email', 'password', 'is_active', 'from_email', 'sent_folder', 'imap_host', 'imap_port', 'imap_encryption', 'smtp_host', 'smtp_port', 'smtp_encryption'];

    protected $hidden = ['password'];

    protected $casts = ['password' => 'encrypted', 'is_active' => 'boolean'];

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSystemAdmin()) {
            return $query;
        }

        return $query->whereIn('our_company_id', $user->branchRoles()->getQuery()
            ->where('is_active', true)
            ->whereNotIn('user_group_id', [8, 9])
            ->whereHas('role')
            ->select('our_company_id'));
    }
}