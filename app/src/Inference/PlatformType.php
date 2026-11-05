<?php

namespace App\Inference;

use Symfony\AI\Platform\PlatformInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Extension port: a kind of inference service. A connection picks one by key, and the type turns the connection's
 * settings into a Symfony AI platform. Implemented by the app itself and by code plugins.
 */
#[AutoconfigureTag('app.platform_type')]
interface PlatformType
{
    public static function key(): string;

    public function label(): string;

    public function create(ResolvedConnection $connection, HttpClientInterface $httpClient): PlatformInterface;
}
