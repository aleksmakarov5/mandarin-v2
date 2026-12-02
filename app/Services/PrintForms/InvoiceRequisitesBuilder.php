<?php

namespace App\Services\PrintForms;

use RuntimeException;

class InvoiceRequisitesBuilder
{
    /**
     * Только подтверждённые соответствия.
     *
     * Отсутствующее значение не превращаем в пустую строку:
     * проверка шаблона должна показать нехватку данных.
     */
    public function build(array $source): array
    {
        $application = $source['application'] ?? null;
        $insurance = $source['insurance'] ?? null;
        $legal = $source['legal_entity'] ?? null;

        if (
            !is_array($application)
            || !is_array($insurance)
            || !is_array($legal)
        ) {
            throw new RuntimeException(
                'Не подготовлены исходные реквизиты документов.'
            );
        }

        $entityType = $this->text($legal, 'entity_type');

        if (!in_array($entityType, ['organization', 'ip'], true)) {
            throw new RuntimeException(
                'У исполнителя не указан корректный тип организации.'
            );
        }
        $entityType = $this->text($legal, 'entity_type');

        if (!in_array($entityType, ['organization', 'ip'], true)) {
            throw new \RuntimeException(
                'У исполнителя не указан корректный тип организации.'
            );
        }

        $isIndividualEntrepreneur = $entityType === 'ip';

        $inn = $this->text($legal, 'inn');

        $kpp = $isIndividualEntrepreneur
            ? ''
            : $this->text($legal, 'kpp');

        $kppLabel = $isIndividualEntrepreneur
            ? ''
            : 'КПП';

        $kppInline = $isIndividualEntrepreneur
            ? ''
            : (
                $kpp !== null && $kpp !== ''
                ? ', КПП ' . $kpp
                : null
            );

        $ogrnLabel = $isIndividualEntrepreneur
            ? 'ОГРНИП'
            : 'ОГРН';

        $taxIdLabel = $isIndividualEntrepreneur
            ? 'ИНН'
            : 'ИНН/КПП';

        /*
         * Для организации неполную пару не выдаём
         * за заполненные реквизиты.
         *
         * Пустое значение сможет обнаружить существующая
         * проверка подготовленного контекста.
         */
        $taxIdValue = $isIndividualEntrepreneur
            ? $inn
            : (
                $inn !== '' && $kpp !== ''
                ? $inn . ' / ' . $kpp
                : ''
            );



        $candidates = [
            // Исполнитель — юридическое лицо филиала дела.
            'fullname' => $this->text($legal, 'full_name'),
            'inn' => $inn,
            'kpp' => $kpp,
            'kpp_label' => $kppLabel,
            'kpp_inline' => $kppInline,

            'ogrn_label' => $ogrnLabel,
            'ogrn' => $this->text($legal, 'ogrn'),
            'address' => $this->text($legal, 'legal_address'),
            'bank' => $this->text($legal, 'bank_name'),

            /*
             * БИК — строка, а не число.
             * Начальные нули сохраняются.
             */
            'bik' => $this->text($legal, 'bik'),

            // Подписант исполнителя.
            'fio' => $this->text($legal, 'director_name'),
            'dolzh' => $this->text($legal, 'director_post'),

            /*
             * Пока в справочнике СК есть только name.
             * Если появится отдельное full_name,
             * используем его приоритетно.
             */
            'ic_fullname' => $this->firstText(
                $insurance,
                ['full_name', 'name']
            ),

            'ic_address' => $this->text(
                $insurance,
                'address'
            ),

            /*
             * Полей сейчас нет в показанной таблице СК.
             * Поддерживаем их без подстановки чужих реквизитов.
             */
            'ic_inn' => $this->text($insurance, 'inn'),
            'ic_kpp' => $this->text($insurance, 'kpp'),

            // Автомобиль и клиент.
            'CarModel' => $this->firstText(
                $application,
                ['CarModel', 'car_model']
            ),

            'gnz' => $this->text($application, 'gnz'),
            'vin' => $this->text($application, 'vin'),
            'mnf_year' => $this->text($application, 'mnf_year'),

            'Client' => $this->firstText(
                $application,
                ['ClientName', 'client_name']
            ),

            'ub_number' => $this->text(
                $application,
                'ub_number'
            ),
            'number' => $this->text($application, 'id'),

            'sch_numb' => $this->text(
                $legal,
                'checking_account'
            ),
            // Корреспондентский счёт банка исполнителя.
            'sch_korr' => $this->text(
                $source['legal_entity'] ?? [],
                'correspondent_account'
            ),

            'id_insuranceCompany' => $this->text(
                $application,
                'numberInsuranceCompanyApplication'
            ),
        ];

        $lossType = $application['ub_type'] ?? null;

        /*
         * Используем согласованную кодировку:
         * 0 — ОСАГО;
         * 1 — КАСКО.
         *
         * Не превращаем отсутствие типа в ОСАГО автоматически.
         */
        $basisField = match ($lossType) {
            0, '0', false => 'osn_osago',
            1, '1', true => 'osn_casco',
            default => null,
        };

        $candidates['osn'] = $basisField === null
            ? null
            : $this->text($insurance, $basisField);

        $placeholders = [];

        foreach ($candidates as $marker => $value) {
            if ($value !== null) {
                $placeholders[$marker] = $value;
            }
        }

        return $placeholders;
    }

    private function text(
        array $data,
        string $key
    ): ?string {
        $value = $data[$key] ?? null;

        if (
            !is_string($value)
            && !is_int($value)
            && !is_float($value)
        ) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function firstText(
        array $data,
        array $keys
    ): ?string {
        foreach ($keys as $key) {
            $value = $this->text($data, $key);

            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }
}