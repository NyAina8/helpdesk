<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middleware\DeprecationMiddleware;
use flight\Engine;
use flight\net\Response;
use PHPUnit\Framework\TestCase;

final class DeprecationMiddlewareTest extends TestCase
{
    public function testBeforeAddsExactlyTheRequiredHeadersWithoutChangingTheResponse(): void
    {
        $response = new Response();
        $response->status(400);
        $response->write('{"erreur":"Données invalides."}');
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['response'])
            ->getMock();
        $app->method('response')->willReturn($response);

        (new DeprecationMiddleware($app))->before([]);

        self::assertSame([
            'Deprecation' => 'true',
            'Sunset' => 'Wed, 30 Jun 2027 23:59:59 GMT',
            'Link' => '</api/v2/commandes>; rel="successor-version"',
        ], $response->headers());
        self::assertSame(400, $response->status());
        self::assertSame('{"erreur":"Données invalides."}', $response->getBody());
    }
}
