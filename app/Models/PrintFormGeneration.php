<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrintFormGeneration extends Model
{
    protected $fillable = [
        'request_key',
        'request_hash',
        'application_id',
        'created_by_user_id',
        'status',
        'form_codes',
        'document_date',
        'with_facsimile',
        'payload',
        'result',
        'error',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'form_codes' => 'array',
        'document_date' => 'date:Y-m-d',
        'with_facsimile' => 'boolean',

        /*
         * В базе контекст хранится в зашифрованном виде.
         */
        'payload' => 'encrypted:array',
        'result' => 'encrypted:array',

        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'created_by_user_id'
        );
    }
}