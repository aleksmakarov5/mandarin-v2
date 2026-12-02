<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LegalEntity extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'full_name',
        'inn',
        'kpp',
        'ogrn',
        'details',
        'legal_address',
        'actual_address',
        'bank_name',
        'bik',
        'checking_account',
        'checking_account',
        'correspondent_account',
        'director_name',
        'phone',
        'email',
        'nds_rate',
        'income_tax_rate',
        'director_post',
        'entity_type',
        'in_face',
    ];

    /*
     * Пути изображений не принимаем через обычный update().
     * Их изменяет только отдельный защищённый контроллер.
     *
     * В JSON физические пути не выдаём.
     */
    protected $hidden = [
        'stamp_image_path',
        'signature_image_path',
        'logo_image_path',

    ];

    protected $casts = [
        'nds_rate' => 'decimal:2',
        'income_tax_rate' => 'decimal:2',
    ];

    public function insuranceCompanies(): HasMany
    {
        return $this->hasMany(InsuranceCompany::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(OurCompany::class, 'id_legal');
    }
}