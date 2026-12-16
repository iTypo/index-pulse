<?php
declare(strict_types=1);

namespace RS\IndexPulse\Middleware;

use Psr\Http\Message\{ResponseInterface, ServerRequestInterface};
use Psr\Http\Server\{MiddlewareInterface, RequestHandlerInterface};
use RS\IndexPulse\SiteKey;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Site\Entity\Site;

final readonly class KeyMiddleware implements MiddlewareInterface
{
    public function __construct(private SiteKey $keys) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $site = $request->getAttribute('site');
        $path = $request->getUri()->getPath();
        if (!$site instanceof Site || !in_array($request->getMethod(), ['GET', 'HEAD'], true)
            || !preg_match('~^/[a-f0-9]{64}\.txt$~D', $path)
            || !$site->getSettings()->get('indexPulse.enabled', false)) {
            return $handler->handle($request);
        }
        $key = $this->keys->forSite($site->getIdentifier());
        if ($path !== '/' . $key . '.txt') {
            return $handler->handle($request);
        }
        $response = (new Response())->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store');
        if ($request->getMethod() === 'GET') {
            $response->getBody()->write($key);
        }
        return $response;
    }
}
