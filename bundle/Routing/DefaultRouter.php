<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Routing;

use Ibexa\Bundle\Core\Routing\DefaultRouter as BaseRouter;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;

class DefaultRouter extends BaseRouter
{
    protected $legacyAwareRoutes = [];

    /**
     * Injects route names that are allowed to run with legacy_mode: true.
     *
     * @param array $routes
     */
    public function setLegacyAwareRoutes(array $routes)
    {
        $this->legacyAwareRoutes = $routes;
    }

    public function matchRequest(Request $request): array
    {
        $this->setContext($this->context->fromRequest($request));
        $attributes = parent::matchRequest($request);

        if (
            isset($attributes['_route'])
            && !$this->isLegacyAwareRoute($attributes['_route'])
            && $this->configResolver->getParameter('legacy_mode') === true
        ) {
            throw new ResourceNotFoundException('Legacy mode activated, default router is bypassed');
        }

        return $attributes;
    }

    /**
     * In legacy_mode Exponential answers every path itself, and its page is user/login; it has no /login.
     */
    public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
    {
        $siteAccess = $parameters['siteaccess'] ?? null;
        if ($siteAccess instanceof SiteAccess) {
            $parameters['siteaccess'] = $siteAccess = $siteAccess->name;
        }

        $url = parent::generate($name, $parameters, $referenceType);
        if ($name === 'login' && $this->configResolver->getParameter('legacy_mode', null, $siteAccess) === true) {
            // The route of this bundle for user/login exists only in a project that imports its routes
            $url = preg_replace('~(?<!/user)/login(?=[?#]|$)~', '/user/login', $url, 1);
        }

        return $url;
    }

    /**
     * Checks if $routeName can be used in legacy mode.
     *
     * @param string $routeName
     *
     * @return bool
     */
    protected function isLegacyAwareRoute($routeName)
    {
        foreach ($this->legacyAwareRoutes as $legacyAwareRoute) {
            if (strpos($routeName, $legacyAwareRoute) === 0) {
                return true;
            }
        }

        return false;
    }
}
