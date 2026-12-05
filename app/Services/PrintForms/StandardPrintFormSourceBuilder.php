<?php

namespace App\Services\PrintForms;

use App\Models\Application;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class StandardPrintFormSourceBuilder
{
    public function build(
        int $applicationId,
        User $user
    ): array {
        $application = Application::query()
            ->findOrFail($applicationId);

        Gate::forUser($user)->authorize(
            'view',
            $application
        );

        Gate::forUser($user)->authorize(
            'viewDocuments',
            $application
        );

        $application->loadMissing([
            'insuranceCompany',
            'ourCompany.legalEntity',
            'city',
        ]);

        $insurance = $application->insuranceCompany;
        $legalEntity = $application->ourCompany?->legalEntity;

        if (!$insurance) {
            throw new RuntimeException(
                'У дела не назначена страховая компания.'
            );
        }

        if (!$legalEntity) {
            throw new RuntimeException(
                'У филиала дела не назначено юридическое лицо.'
            );
        }

        $city = $application->city?->name;

        if (!$city && $application->id_city) {
            $city = DB::table('cities')
                ->where('id', $application->id_city)
                ->value('name');
        }

        $serviceDescription = null;

        if ($application->id_service) {
            $serviceColumn = Schema::hasColumn(
                'services',
                'service_description'
            )
                ? 'service_description'
                : 'name';

            $serviceDescription = DB::table('services')
                ->where('id', $application->id_service)
                ->value($serviceColumn);
        }

        $ourEmail = trim(
            (string) ($application->ourCompany?->email ?? '')
        );

        $mrk = null;

        if ($application->id_MRK) {
            $mrk = DB::table('users')
                ->where('id', $application->id_MRK)
                ->first([
                    'id',
                    'name',
                    'phone',
                ]);
        }

        $troubleshooting = DB::table('troubleshootings')
            ->where('application_id', $application->id)
            ->orderBy('id')
            ->get()
            ->map(function ($row): array {
                $partName = trim((string) (
                    $row->PartName ?? ''
                ));

                $image = trim((string) (
                    $row->img ?? ''
                ));

                $conclusion = trim((string) (
                    $row->{'Сonclusion'}
                    ?? $row->Conclusion
                    ?? ''
                ));

                if ($image !== '') {
                    $partName .= ' (' . $image . ')';
                }

                if ($conclusion !== '') {
                    $partName .= ' — ' . $conclusion;
                }

                return [
                    'PartName' => trim($partName),
                    'Work' => trim((string) (
                        $row->Work ?? ''
                    )),
                ];
            })
            ->values()
            ->all();

        return [
            'application_id' => (int) $application->id,
            'insurance_company_id' => (int) $insurance->id,
            'legal_entity_id' => (int) $legalEntity->id,

            'application' => array_merge(
                $application->getAttributes(),
                [
                    'city' => $city,
                    'service_description' => $serviceDescription,
                    'our_email' => $ourEmail,
                ]
            ),

            'insurance' => $insurance->getAttributes(),
            'legal_entity' => $legalEntity->getAttributes(),

            'parts' => DB::table('spare_parts')
                ->where('application_id', $application->id)
                ->orderBy('id')
                ->get()
                ->map(fn($row): array => (array) $row)
                ->all(),

            'works' => DB::table('works')
                ->where('application_id', $application->id)
                ->orderBy('id')
                ->get()
                ->map(fn($row): array => (array) $row)
                ->all(),

            'troubleshooting' => $troubleshooting,
            'planned_works' => DB::table('plan_works')
                ->where('application_id', $application->id)
                ->where('approval_status', 'approved')
                ->orderBy('id')
                ->get()
                ->map(fn($row): array => (array) $row)
                ->all(),

            'mrk' => $mrk
                ? [
                    'name' => (string) ($mrk->name ?? ''),
                    'phone' => (string) ($mrk->phone ?? ''),
                    'short_name' => $this->shortName(
                        (string) ($mrk->name ?? '')
                    ),
                ]
                : [
                    'name' => '',
                    'phone' => '',
                    'short_name' => '',
                ],
        ];
    }

    private function shortName(string $name): string
    {
        $parts = preg_split(
            '/\s+/u',
            trim($name),
            -1,
            PREG_SPLIT_NO_EMPTY
        );

        if (!$parts) {
            return '';
        }

        $result = $parts[0];

        foreach (array_slice($parts, 1, 2) as $part) {
            $result .= ' ' . mb_substr(
                $part,
                0,
                1,
                'UTF-8'
            ) . '.';
        }

        return $result;
    }
}