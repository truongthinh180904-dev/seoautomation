<?php

namespace Tests\Unit;

use App\Agents\WritingAgent;
use App\Services\AI\AIProviderService;
use App\Services\AI\PromptBuilderService;
use Mockery;
use Tests\TestCase;

class WritingAgentRawJsonRecoveryTest extends TestCase
{
    public function test_malformed_json_response_strips_json_wrapper_and_extracts_clean_html(): void
    {
        $agent = new class(Mockery::mock(AIProviderService::class), Mockery::mock(PromptBuilderService::class)) extends WritingAgent
        {
            public function exposeBuildFromRaw(string $content, string $keyword): array
            {
                return $this->buildArticleFromRawResponse($content, $keyword);
            }
        };

        $malformedJson = '{"title":"Tiêu chí lựa chọn nha khoa uy tín quận 1","content":"<p>Đoạn mở đầu.</p>'."\n".'<h2>Tiêu chí 1</h2><p>Chi tiết "chuyên môn" rõ ràng.</p>","excerpt":"Tóm tắt ngắn."}';

        $parsed = $agent->exposeBuildFromRaw($malformedJson, 'nha khoa uy tín quận 1');

        $this->assertEquals('Tiêu chí lựa chọn nha khoa uy tín quận 1', $parsed['title']);
        $this->assertEquals('Tóm tắt ngắn.', $parsed['excerpt']);
        $this->assertStringNotContainsString('{"title":', $parsed['content']);
        $this->assertStringNotContainsString('"content":', $parsed['content']);
        $this->assertStringNotContainsString('"excerpt":', $parsed['content']);
        $this->assertStringContainsString('<h2>Tiêu chí 1</h2>', $parsed['content']);
    }
}
