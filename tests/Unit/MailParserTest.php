<?php

namespace Tests\Unit;

use App\Services\Mail\MailParser;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class MailParserTest extends TestCase
{
    private function rule(string $text, string $sender = ''): ?array
    {
        $method = new ReflectionMethod(MailParser::class, 'rule');
        return $method->invoke(new MailParser(), $text, $sender);
    }

    public function test_it_recognizes_old_insurance_subject_formats(): void
    {
        $this->assertSame('ingos', $this->rule('707-75-12345/26 ремонт', 'robot@ingos.ru')['parser']);
        $this->assertSame('sogaz', $this->rule('SGZA123456 КАСКО', 'notify@sogaz.ru')['parser']);
        $this->assertSame('vsk', $this->rule('Направление № 12345678', 'notify@vsk.ru')['parser']);
        $this->assertSame('ugoria', $this->rule('Уведомление № UG-12345', 'notify@yugoria.ru')['parser']);
        $this->assertSame('reso', $this->rule('Результат ПР-12345', 'notify@reso.ru')['parser']);
    }

    public function test_it_extracts_sogaz_claim_and_casco(): void
    {
        $rule = $this->rule('SGZA123456 КАСКО\nУбыток: UB-77\nКлиент: Иван Иванов', 'notify@sogaz.ru');
        $this->assertSame('UB-77', $rule['claim']);
        $this->assertSame('Иван Иванов', $rule['client']);
        $this->assertTrue($rule['casco']);
    }
}