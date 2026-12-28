<?php

namespace Tests\Unit;

use App\Services\Chatbot\AuraAgentBrain;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AuraAgentBrainKeywordTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_normalize_keyword(string $raw, string $expected): void
    {
        $this->assertSame($expected, AuraAgentBrain::normalizeKeyword($raw));
    }

    public static function cases(): array
    {
        return [
            'trailing nha' => ['nha khoa sài gòn giá rẻ nha', 'nha khoa sài gòn giá rẻ'],
            'trailing nhé đi' => ['bọc răng sứ giá bao nhiêu đi nhé', 'bọc răng sứ giá bao nhiêu'],
            'leading polite' => ['giúp mình nha khoa quận 1', 'nha khoa quận 1'],
            'keeps inner nha' => ['nha khoa uy tín tphcm', 'nha khoa uy tín tphcm'],
            'only nha khoa' => ['nha khoa', 'nha khoa'],
            'punctuation' => ['"niềng răng trong suốt ạ!"', 'niềng răng trong suốt'],
        ];
    }

    public function test_greeting_detection(): void
    {
        foreach (['xin chào', 'Hello!', 'chào bạn nhé', 'hi', 'cảm ơn bạn', 'bạn làm được gì'] as $g) {
            $this->assertTrue(AuraAgentBrain::isGreeting($g), $g);
        }
        foreach (['viết bài nha khoa', 'xin chào hãy viết bài về niềng răng', 'phân tích gsc'] as $n) {
            $this->assertFalse(AuraAgentBrain::isGreeting($n), $n);
        }
    }
}