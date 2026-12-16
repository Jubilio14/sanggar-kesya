<?php

use App\Http\Middleware\RequireCsrfToken;
use App\Services\RevenueReportExportService;
use App\Support\ReceiptTemplateData;
use App\Support\WebContentPolicy;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

function csrfSecurityMiddleware(): RequireCsrfToken
{
    return new class(Mockery::mock(Application::class), new Encrypter(str_repeat('a', 32), 'AES-256-CBC')) extends RequireCsrfToken {
        protected $addHttpCookie = false;
        protected function runningUnitTests() { return false; }
    };
}

function csrfSecurityRequest(array $headers = [], string $method = 'POST'): Request
{
    $request = Request::create('https://kesya.test/checkout', $method, [], [], [], $headers);
    $session = new Store('test', new ArraySessionHandler(120));
    $session->put('_token', str_repeat('t', 40));
    $request->setLaravelSession($session);
    return $request;
}

test('csrf token is mandatory even with same origin fetch metadata', function () {
    $middleware = csrfSecurityMiddleware();
    $next = fn () => new Response('ok');
    expect(fn () => $middleware->handle(csrfSecurityRequest(['HTTP_SEC_FETCH_SITE' => 'same-origin']), $next))->toThrow(TokenMismatchException::class);
    expect(fn () => $middleware->handle(csrfSecurityRequest(['HTTP_X_CSRF_TOKEN' => 'invalid']), $next))->toThrow(TokenMismatchException::class);
    $valid = ['HTTP_X_CSRF_TOKEN' => str_repeat('t', 40), 'HTTP_ORIGIN' => 'https://kesya.test', 'HTTP_SEC_FETCH_SITE' => 'same-origin'];
    expect($middleware->handle(csrfSecurityRequest($valid), $next)->getStatusCode())->toBe(200);
    expect($middleware->handle(csrfSecurityRequest([], 'GET'), $next)->getStatusCode())->toBe(200);
});

test('cross origin writes are rejected even when a token is supplied', function () {
    $middleware = csrfSecurityMiddleware();
    foreach ([['HTTP_ORIGIN' => 'https://other.test'], ['HTTP_SEC_FETCH_SITE' => 'cross-site'], ['HTTP_SEC_FETCH_SITE' => 'same-site']] as $headers) {
        expect(fn () => $middleware->handle(csrfSecurityRequest([...$headers, 'HTTP_X_CSRF_TOKEN' => str_repeat('t', 40)]), fn () => new Response('unexpected')))->toThrow(HttpException::class);
    }
});

test('content policy disallows inline event handlers and eval', function () {
    $policy = WebContentPolicy::full('test-nonce');
    expect($policy)->toContain("script-src 'self' 'nonce-test-nonce'", "script-src-attr 'none'", "object-src 'none'", "connect-src 'self'")->not->toContain("'unsafe-eval'", "script-src 'unsafe-inline'");
});

test('receipt rendering is single pass and style values are restricted', function () {
    expect(ReceiptTemplateData::render('{{ customer_name }}', ['customer_name' => '{{ total }} <script>text</script>', 'total' => '100']))->toBe('{{ total }} <script>text</script>');
    expect(ReceiptTemplateData::printStyle(['paper_width' => 100, 'font_size' => 50, 'alignment' => 'left; color:red']))->toBe(['width' => 58, 'fontSize' => 11, 'alignment' => 'left']);
    expect(ReceiptTemplateData::printStyle(['paper_width' => 58, 'font_size' => 12, 'alignment' => 'center'], 80))->toBe(['width' => 80, 'fontSize' => 12, 'alignment' => 'center']);
});

test('csv neutralizes formula prefixes including unicode whitespace and fullwidth signs', function () {
    foreach (["=1+1", "\ttext", "\u{00a0}@SUM(1)", "\u{FEFF}+1", '＝1+1'] as $text) {
        expect(RevenueReportExportService::safeText($text))->toBe("'".$text);
    }
    expect(RevenueReportExportService::safeText('Transfer BCA'))->toBe('Transfer BCA');
});
