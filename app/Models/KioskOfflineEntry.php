<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KioskOfflineEntry extends Model
{
    public const ACTIONS = ['sign_in', 'going_out', 'returning', 'sign_out'];

    protected $fillable = [
        'uuid',
        'site_id',
        'claimed_employee_id',
        'employee_id',
        'action',
        'reason',
        'occurred_at',
        'received_at',
        'result',
        'message',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'received_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function actionLabel(): string
    {
        return [
            'sign_in' => 'Sign in',
            'going_out' => 'Going out',
            'returning' => 'Returning',
            'sign_out' => 'Sign out',
        ][$this->action] ?? $this->action;
    }
}
