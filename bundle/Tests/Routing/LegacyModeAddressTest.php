<?php

/**
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\Routing;

use eZ\Bundle\EzPublishLegacyBundle\Routing\DefaultRouter;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Core\MVC\Symfony\SiteAccess;
use Ibexa\Core\MVC\Symfony\SiteAccess\SiteAccessRouterInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Yaml\Yaml;

/**
 * The address a visitor is sent to has to exist in the siteaccess: with legacy_mode Exponential answers, and it
 * knows user/login only.
 */
class LegacyModeAddressTest extends TestCase
{
    #[DataProvider('addresses')]
    public function testAddress(array $legacyModes, bool $bundleRoutes, string $route, array $parameters, string $expected, int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH): void
    {
        self::assertSame($expected, $this->router($legacyModes, $bundleRoutes)->generate($route, $parameters, $referenceType));
    }

    public static function addresses(): iterable
    {
        yield 'legacy_mode' => [['current' => true], true, 'login', [], '/user/login'];
        yield 'siteaccess of the Platform' => [['current' => false], true, 'login', [], '/login'];
        yield 'another route in legacy_mode' => [['current' => true], true, 'logout', [], '/logout'];
        yield 'link to a siteaccess with legacy_mode' => [['current' => false, 'old' => true], true, 'login', ['siteaccess' => 'old'], '/user/login'];
        yield 'link to a siteaccess of the Platform' => [['current' => true, 'new' => false], true, 'login', ['siteaccess' => 'new'], '/login'];
        yield 'routes of the bundle not imported' => [['current' => true], false, 'login', [], '/user/login'];
        yield 'siteaccess as an object' => [['current' => false, 'old' => true], false, 'login', ['siteaccess' => new SiteAccess('old')], '/user/login'];
        yield 'siteaccess of the Platform as an object' => [['current' => true, 'new' => false], false, 'login', ['siteaccess' => new SiteAccess('new')], '/login'];
        yield 'absolute address' => [['current' => true], false, 'login', [], 'http://localhost/user/login', UrlGeneratorInterface::ABSOLUTE_URL];
    }

    private function router(array $legacyModes, bool $bundleRoutes): DefaultRouter
    {
        $routes = new RouteCollection();
        $routes->add('login', new Route('/login'));
        $routes->add('logout', new Route('/logout'));
        if ($bundleRoutes) {
            foreach (Yaml::parseFile(__DIR__ . '/../../Resources/config/routing.yml') as $name => $route) {
                $routes->add($name, new Route($route['path'], $route['defaults'] ?? [], $route['requirements'] ?? []));
            }
        }
        $loader = new class($routes) extends Loader {
            public function __construct(private readonly RouteCollection $routes)
            {
                parent::__construct();
            }

            public function load(mixed $resource, ?string $type = null): mixed
            {
                return $this->routes;
            }

            public function supports(mixed $resource, ?string $type = null): bool
            {
                return true;
            }
        };

        $configResolver = $this->createStub(ConfigResolverInterface::class);
        $configResolver->method('getParameter')->willReturnCallback(
            static fn (string $name, ?string $namespace = null, ?string $scope = null) => $legacyModes[$scope ?? 'current']
        );

        $container = new Container();
        $container->set('routing.loader', $loader);
        $router = new DefaultRouter($container, 'routes');
        $router->setConfigResolver($configResolver);
        $router->setSiteAccessRouter($this->createStub(SiteAccessRouterInterface::class));

        return $router;
    }
}
