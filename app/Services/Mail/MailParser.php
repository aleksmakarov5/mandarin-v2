<?php

namespace App\Services\Mail;

use App\Models\Application;
use App\Models\MailMessage;
use Illuminate\Support\Facades\DB;

final class MailParser
{
    public function parse(MailMessage $message, int $branchId): ?Application
    {
        if ($message->is_outgoing || $message->application_id || $message->parsed_at) return null;
        $text = trim($message->subject."\n".$message->body_text);
        if (preg_match('/\bzn-(\d{1,8})\s*!/iu', $message->subject, $pzn)) {
            $application = Application::query()->whereKey((int) $pzn[1])->where('our_company', $branchId)->first();
            if (!$application) {
                $message->update(['parsed_at' => now(), 'parser' => 'pzn-unmatched']);
                app(MailParserAudit::class)->record($message, $branchId, 'unmatched', 'pzn-unmatched', null, null, ['application_id' => (int) $pzn[1]]);
                return null;
            }
            $application->forceFill(['ic_answer' => true, 'ic_answer_date' => now()])->save();
            $message->update(['application_id' => $application->id, 'parsed_at' => now(), 'parser' => 'pzn']);
            app(MailParserAudit::class)->record($message, $branchId, 'matched', 'pzn', $application->id, null, ['application_id' => $application->id]);
            return $application;
        }
        $rule = $this->rule($text, (string) $message->sender);
        if (!$rule || $rule['number'] === '') {
            $message->update(['parsed_at' => now(), 'parser' => 'unmatched']);
            app(MailParserAudit::class)->record($message, $branchId, 'unmatched', 'unmatched');
            return null;
        }
        $query = Application::query()->where('our_company', $branchId)
            ->where('id_insuranceCompany', $rule['insurance_id'])
            ->where('numberInsuranceCompanyApplication', $rule['number']);
        $application = $query->first();
        if (!$application) {
            $application = Application::create([
                'our_company' => $branchId,
                'id_insuranceCompany' => $rule['insurance_id'],
                'numberInsuranceCompanyApplication' => $rule['number'],
                'id_status' => 1,
                'CarModel' => $rule['model'] ?? ' ',
                'gnz' => $rule['gnz'] ?? null,
                'vin' => $rule['vin'] ?? null,
                'ClientName' => $rule['client'] ?? null,
                'ub_number' => $rule['claim'] ?? null,
                'ub_type' => (bool) ($rule['casco'] ?? false),
            ]);
        }
        $message->update(['application_id' => $application->id, 'parsed_at' => now(), 'parser' => $rule['parser']]);
        app(MailParserAudit::class)->record($message, $branchId, 'matched', $rule['parser'], $application->id, null, $rule);
        return $application;
    }

    private function rule(string $text, string $sender): ?array
    {
        $lower = mb_strtolower($text.' '.$sender);
        if (str_contains($lower, 'sogaz') || preg_match('/\bsgza[\w-]*/iu', $text)) {
            preg_match('/\b(?:sgza[\w-]*|(?:№\s*)?[0-9]{4,}[\w-]*)\b/iu', $text, $m);
            $result = $this->result(5, $m[0] ?? '', 'sogaz', $text);
            preg_match('/(?:убыток|заявлени[ея]|дело)\s*[:№#-]?\s*([\p{L}\p{N}_-]+)/iu', $text, $claim);
            preg_match('/(?:клиент|страхователь)\s*[:№-]?\s*([^\r\n,;]+)/iu', $text, $client);
            $result['claim'] = $claim[1] ?? null;
            $result['client'] = isset($client[1]) ? trim($client[1]) : null;
            $result['casco'] = str_contains($lower, 'каско');
            return $result;
        }
        if (str_contains($lower, 'ingos') || preg_match('/\b707-[0-9-]+(?:\/[0-9]{2})?/u', $text)) {
            preg_match('/\b707-[0-9-]+(?:\/[0-9]{2})?/u', $text, $m);
            $number = trim($m[0] ?? '');
            if ($number !== '') {
                if (!str_contains($number, '-')) $number = '707-75-'.$number;
                if (!str_contains($number, '/')) $number .= '/26';
                $number = mb_substr($number, 0, 17);
            }
            return $this->result(3, $number, 'ingos', $text);
        }
        if (str_contains($lower, 'vsk') || str_contains($lower, 'вск')) {
            preg_match('/(?:направление|№|:)[^\d]{0,8}(\d{5,10})/iu', $text, $m);
            return $this->result(1, $m[1] ?? '', 'vsk', $text);
        }
        if (str_contains($lower, 'югория') || str_contains($lower, 'yugoria')) {
            preg_match('/№\s*([\w-]{4,})/u', $text, $m);
            return $this->result(7, $m[1] ?? '', 'ugoria', $text);
        }
        if (str_contains($lower, 'ресо') || str_contains($lower, 'reso')) {
            preg_match('/\b(?:пр|ат)\s*[\w-]{2,}/iu', $text, $m);
            return $this->result(4, $m[0] ?? '', 'reso', $text);
        }
        return null;
    }

    private function result(int $insurance, string $number, string $parser, string $text): array
    {
        preg_match('/\bVIN\s*[:#-]?\s*([A-HJ-NPR-Z0-9]{11,17})/iu', $text, $vin);
        preg_match('/\b([А-ЯA-Z]\d{3}[А-ЯA-Z]{2}\d{2,3})\b/u', $text, $gnz);
        preg_match('/\b(?:модель|автомобиль|марка)\s*[:№-]?\s*([^\r\n,;]+)/iu', $text, $model);
        return ['insurance_id' => $insurance, 'number' => trim($number, " \t\r\n,.;"), 'parser' => $parser, 'vin' => $vin[1] ?? null, 'gnz' => $gnz[1] ?? null, 'model' => isset($model[1]) ? trim($model[1]) : null];
    }
}