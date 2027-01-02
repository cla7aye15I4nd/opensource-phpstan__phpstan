<?php declare(strict_types = 1);

namespace App\OAuth;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** The API as an OAuth server, and the only resource that its tokens open. */
final readonly class Issuer
{
    public string $resource;

    public function __construct(#[Autowire(env: 'ORIGIN')] public string $url)
    {
        $this->resource = $url . '/api/mcp/claude';
    }
}
