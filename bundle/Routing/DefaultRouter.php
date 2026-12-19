<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Routing;

use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\CacheWarmer\WarmableInterface;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Matcher\RequestMatcherInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

/**
 * Decorates the platform's default router: in a siteaccess with legacy_mode: true, only the routes declared
 * legacy aware are matched, so every other request falls through to the legacy kernel.
 *
 * The platform's own default router is final from Ibexa 6 on, so this class wraps it instead of extending it.
 */
class DefaultRouter implements RouterInterface, RequestMatcherInterface, WarmableInterface
{
    /** @var string[] */
    protected $legacyAwareRoutes = [];

    public function __construct(
        private readonly RouterInterface & RequestMatcherInterface $innerRouter,
        private readonly ConfigResolverInterface $configResolver
    ) {
    }

    /**
     * Injects route names that are allowed to run with legacy_mode: true.
     *
     * @param string[] $routes
     */
    public function setLegacyAwareRoutes(array $routes): void
    {
        $this->legacyAwareRoutes = $routes;
    }

    public function matchRequest(Request $request): array
    {
        $attributes = $this->innerRouter->matchRequest($request);

        if (
            isset($attributes['_route'])
            && !$this->isLegacyAwareRoute($attributes['_route'])
            && $this->configResolver->getParameter('legacy_mode') === true
        ) {
            throw new ResourceNotFoundException('Legacy mode activated, default router is bypassed');
        }

        return $attributes;
    }

    public function match(string $pathinfo): array
    {
        return $this->innerRouter->match($pathinfo);
    }

    public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
    {
        return $this->innerRouter->generate($name, $parameters, $referenceType);
    }

    public function getRouteCollection(): RouteCollection
    {
        return $this->innerRouter->getRouteCollection();
    }

    public function setContext(RequestContext $context): void
    {
        $this->innerRouter->setContext($context);
    }

    public function getContext(): RequestContext
    {
        return $this->innerRouter->getContext();
    }

    public function warmUp(string $cacheDir, ?string $buildDir = null): array
    {
        return $this->innerRouter instanceof WarmableInterface ? $this->innerRouter->warmUp($cacheDir, $buildDir) : [];
    }

    /**
     * Checks if $routeName can be used in legacy mode.
     */
    protected function isLegacyAwareRoute(string $routeName): bool
    {
        foreach ($this->legacyAwareRoutes as $legacyAwareRoute) {
            if (strpos($routeName, $legacyAwareRoute) === 0) {
                return true;
            }
        }

        return false;
    }
}
