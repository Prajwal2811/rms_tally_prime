<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LedgerCollector extends Model
{
    use HasFactory;


    protected $table = 'rms_ledger_collectors';
    protected $fillable = [
        'company',
        'ledger_name',
        'ledger_under',
        'collector_id'
    ];

    public function collector()
    {
        return $this->belongsTo(Collector::class, 'collector_id');
    }
}
