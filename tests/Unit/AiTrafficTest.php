<?php

namespace Tests\Unit;

use App\Support\Tracker;
use PHPUnit\Framework\TestCase;

/**
 * Yapay zekâ tarayıcıları doğru adla tanınır (panel › Analitik › Yapay zekâ) ve asistanlardan gelen ziyaretlerin
 * kaynağı tek biçime çevrilir (chat.openai.com, ChatGPT uygulaması → chatgpt.com).
 */
class AiTrafficTest extends TestCase
{
    public function test_ai_bots_are_named(): void
    {
        $this->assertSame('GPTBot', Tracker::aiBot('Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)'));
        $this->assertSame('ChatGPT-User', Tracker::aiBot('Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot'));
        $this->assertSame('OAI-SearchBot', Tracker::aiBot('Mozilla/5.0 (compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot)'));
        $this->assertSame('Claude-User', Tracker::aiBot('Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-User/1.0; +Claude-User@anthropic.com)'));
        $this->assertSame('PerplexityBot', Tracker::aiBot('Mozilla/5.0 (compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)'));
        $this->assertSame('Applebot', Tracker::aiBot('Mozilla/5.0 (Macintosh) Safari/605.1.15 (Applebot/0.1; +http://www.apple.com/go/applebot)'));
        $this->assertSame('Bingbot', Tracker::aiBot('Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'));
        $this->assertNull(Tracker::aiBot('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 Safari/605.1.15'));
        $this->assertNull(Tracker::aiBot(null));
    }

    public function test_ai_sources_are_normalized(): void
    {
        $this->assertSame('chatgpt.com', Tracker::normalizeSource('chat.openai.com'));
        $this->assertSame('chatgpt.com', Tracker::normalizeSource('com.openai.chatgpt'));
        $this->assertSame('perplexity.ai', Tracker::normalizeSource('www.perplexity.ai'));
        $this->assertSame('gemini.google.com', Tracker::normalizeSource('bard.google.com'));
        $this->assertSame('google.com', Tracker::normalizeSource('google.com'));
        $this->assertNull(Tracker::normalizeSource(null));
    }
}
