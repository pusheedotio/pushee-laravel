<?php

declare(strict_types=1);

namespace Pushee\Laravel\Http;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * A PSR-18 client on top of Laravel's HTTP client, so the SDK's requests show up in Http::fake(),
 * Http::assertSent() and the HTTP client events of your app.
 *
 * @internal
 */
final class LaravelHttpClient implements ClientInterface
{
    /**
     * @param  \Closure(): Factory  $factory  resolved per request, so a later Http::fake() is seen
     */
    public function __construct(private readonly \Closure $factory, private readonly float $timeout) {}

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $headers = [];

        foreach ($request->getHeaders() as $name => $values) {
            $headers[$name] = implode(', ', $values);
        }

        $pending = ($this->factory)()
            ->withOptions([
                'timeout' => $this->timeout,
                'connect_timeout' => min($this->timeout, 10.0),
                'allow_redirects' => false,
            ])
            ->withHeaders($headers);

        $body = (string) $request->getBody();

        if ($body !== '') {
            $pending = $pending->withBody($body, $request->getHeaderLine('Content-Type') ?: 'application/json');
        }

        try {
            return $pending->send($request->getMethod(), (string) $request->getUri())->toPsrResponse();
        } catch (ConnectionException $e) {
            throw new class($e->getMessage(), $request, $e) extends \RuntimeException implements NetworkExceptionInterface
            {
                public function __construct(string $message, private readonly RequestInterface $request, \Throwable $previous)
                {
                    parent::__construct($message, 0, $previous);
                }

                public function getRequest(): RequestInterface
                {
                    return $this->request;
                }
            };
        }
    }
}
