<?php

namespace Modules\Configuration\Models;

use Illuminate\Database\Eloquent\Model;

class Counter extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $guarded = ['id'];

    protected $append = [
        'encrypted_id',
    ];

    /**
     * Get the medicine count
     */
    public function getEncryptedIdAttribute()
    {
        return encrypt($this->id);
    }

    /**
     * Get the printer associated with the counter.
     */
    public function printer()
    {
        return $this->belongsTo(Printer::class, 'printer_id');
    }

    /**
     * Get the outlet associated with the counter.
     */
    public function outlet()
    {
        return $this->belongsTo(Outlet::class, 'outlet_id');
    }

    public const DEFAULT_NAME = 'Default Counter';

    /**
     * The outlet's default counter: the one named "Default Counter", otherwise the outlet's
     * first counter, otherwise a new "Default Counter" (no printer, so receipts print via the browser).
     */
    public static function defaultForOutlet(int $outletId, int $companyId): self
    {
        $base = static::where('del_status', 'Live')
            ->where('company_id', $companyId)
            ->where('outlet_id', $outletId);

        return (clone $base)->where('name', self::DEFAULT_NAME)->orderBy('id')->first()
            ?? (clone $base)->orderBy('id')->first()
            ?? static::create([
                'name' => self::DEFAULT_NAME,
                'outlet_id' => $outletId,
                'company_id' => $companyId,
                'printer_id' => null,
                'del_status' => 'Live',
            ]);
    }
}

