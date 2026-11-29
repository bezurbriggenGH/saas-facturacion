<?php

namespace App\Models;

use App\Enums\TaxCondition;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = ['tenant_id', 'name', 'tax_id', 'tax_condition', 'email'];

    protected function casts(): array
    {
        return ['tax_condition' => TaxCondition::class];
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
