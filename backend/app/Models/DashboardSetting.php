<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

/**
 * Pengaturan global dashboard (stok minimum, peringatan kedaluwarsa).
 * Satu dokumen dengan _id tetap 'global'.
 */
// [TAG: MODEL_DASHBOARD_SETTING]
class DashboardSetting extends Model
{
    protected $collection = 'settings';

    protected $fillable = [
        'minStock',
        'expiryDays',
    ];
}
