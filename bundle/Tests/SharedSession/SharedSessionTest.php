<?php

/**
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\SharedSession;

use eZ\Bundle\EzPublishLegacyBundle\EventListener\RequestListener;
use eZ\Bundle\EzPublishLegacyBundle\EventListener\SessionCookieListener;
use eZ\Bundle\EzPublishLegacyBundle\EventListener\SharedSessionListener;
use eZ\Bundle\EzPublishLegacyBundle\LegacyMapper\Security;
use eZ\Bundle\EzPublishLegacyBundle\LegacyMapper\Session as SessionMapper;
use eZ\Publish\Core\MVC\Legacy\Event\PostBuildKernelEvent;
use eZ\Publish\Core\MVC\Legacy\Event\PreBuildKernelEvent;
use eZ\Publish\Core\MVC\Legacy\Kernel;
use eZ\Publish\Core\MVC\Legacy\Security\LegacyToken;
use eZ\Publish\Core\MVC\Legacy\Session\LegacyRequestSessionStorage;
use eZSession;
use eZUser;
use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Contracts\Core\Repository\UserService;
use Ibexa\Contracts\Core\Repository\Values\User\User as APIUser;
use Ibexa\Contracts\Core\Repository\Values\User\UserReference;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

require_once __DIR__ . '/exponential.php';

/**
 * Exponential and the Platform use one session, that of the main request.
 */
class SharedSessionTest extends TestCase
{
    private const EDITOR = 14;
    private const ANONYMOUS = 10;

    private bool $legacyMode = true;

    private int $currentUserId = self::ANONYMOUS;

    private TokenStorage $tokenStorage;

    protected function setUp(): void
    {
        $this->tokenStorage = new TokenStorage();
        eZUser::$sessionIsEnded = false;
        eZSession::$session = null;
        unset($GLOBALS['eZSiteBasics']);
    }

    public function testExponentialGetsTheSessionOfTheRequest(): void
    {
        $request = $this->request($this->session());
        $session = $this->sessionParameters($request);

        self::assertTrue($session['configured']);
        self::assertSame('IBX_SESSION_ID', $session['name']);
        self::assertTrue($session['has_previous']);
        self::assertInstanceOf(LegacyRequestSessionStorage::class, $session['storage']);
    }

    public function testTwoSiteAccessesWithDifferentSessionNames(): void
    {
        foreach (['IBX_SESSION_ID_site', 'IBX_SESSION_ID_admin'] as $name) {
            self::assertSame($name, $this->sessionParameters($this->request($this->session([], $name)))['name']);
        }
    }

    public function testCommandLineHasNoSession(): void
    {
        $session = $this->sessionParameters(null);

        self::assertFalse($session['configured']);
        self::assertFalse($session['storage']);
    }

    public function testVisitorWithoutSessionGetsNone(): void
    {
        $session = $this->session();
        $request = $this->request($session, false);
        $this->sessionParameters($request);
        self::assertSame(self::ANONYMOUS, $this->userAtFirewall($request));

        self::assertFalse($session->isStarted());
        self::assertSame(0, $session->getUsageIndex());
    }

    public function testSignInInExponentialStaysForTheNextRequest(): void
    {
        $request = $this->request($this->session(['eZUserLoggedInID' => self::EDITOR]));

        self::assertSame(self::EDITOR, $this->userAtFirewall($request));
    }

    public function testOutsideLegacyModeTheUserComesFromThePlatform(): void
    {
        $this->legacyMode = false;

        self::assertSame(self::ANONYMOUS, $this->userAtFirewall($this->request($this->session(['eZUserLoggedInID' => self::EDITOR]))));
    }

    public function testTheUserComesFromExponential(): void
    {
        eZUser::$sessionIsEnded = true;

        $session = $this->session(['eZUserLoggedInID' => self::EDITOR]);
        self::assertSame(self::ANONYMOUS, $this->userAtFirewall($this->request($session)));
        self::assertSame(self::ANONYMOUS, $session->get('eZUserLoggedInID'));
        self::assertSame(self::ANONYMOUS, $this->currentUserId, 'At the end of all listeners');
    }

    public function testARequestWithoutTheSessionLeavesTheSignIn(): void
    {
        $session = $this->session(['eZUserLoggedInID' => self::EDITOR]);

        $GLOBALS['eZSiteBasics'] = ['session-required' => false];
        self::assertSame(self::ANONYMOUS, $this->userAtFirewall($this->request($session)));
        self::assertSame(self::EDITOR, $session->get('eZUserLoggedInID'));

        $GLOBALS['eZSiteBasics'] = ['session-required' => true];
        $this->currentUserId = self::ANONYMOUS;
        self::assertSame(self::EDITOR, $this->userAtFirewall($this->request($session)), 'The next request');
    }

    public function testAnEndedSessionEndsAtTheRequestAfterOneWithoutTheSession(): void
    {
        eZUser::$sessionIsEnded = true;
        $session = $this->session(['eZUserLoggedInID' => self::EDITOR]);

        $GLOBALS['eZSiteBasics'] = ['session-required' => false];
        self::assertSame(self::ANONYMOUS, $this->userAtFirewall($this->request($session)));

        $GLOBALS['eZSiteBasics'] = ['session-required' => true];
        $this->currentUserId = self::ANONYMOUS;
        self::assertSame(self::ANONYMOUS, $this->userAtFirewall($this->request($session)));
        self::assertSame(self::ANONYMOUS, $session->get('eZUserLoggedInID'));
    }

    public function testOtherValuesOfTheSessionStay(): void
    {
        foreach ([[], ['eZUserLoggedInID' => self::ANONYMOUS], ['eZUserLoggedInID' => 0]] as $attributes) {
            $session = $this->session($attributes + ['another_value' => ['user_id' => self::EDITOR]]);

            self::assertSame(self::ANONYMOUS, $this->userAtFirewall($this->request($session)));
            self::assertSame(['user_id' => self::EDITOR], $session->get('another_value'));
        }
    }

    public function testVisitorWithTheCookieOfAnotherSessionNameGetsNoSession(): void
    {
        $session = $this->session([], 'IBX_SESSION_ID_site');
        $request = $this->request($session, false);
        $request->cookies->set('IBX_SESSION_ID_admin', 'id');

        self::assertFalse($this->sessionParameters($request)['has_previous']);
        self::assertSame(self::ANONYMOUS, $this->userAtFirewall($request));
        self::assertFalse($session->isStarted());
        self::assertSame(0, $session->getUsageIndex());
    }

    public function testThePlatformKeepsItsOwnUser(): void
    {
        $this->signInOnPlatform();
        $token = $this->tokenStorage->getToken();
        $user = $token->getUser();
        $request = $this->request($this->session(['eZUserLoggedInID' => 20]));
        $dispatcher = new EventDispatcher();
        // The listener of the bundle, and one a project has put in its place
        $dispatcher->addSubscriber($this->requestListener());
        $dispatcher->addListener(KernelEvents::REQUEST, function (): void {
            $this->tokenStorage->getToken()->setUser(new InMemoryUser('of the project', null));
        });
        $dispatcher->addSubscriber($this->listener());

        $kernel = $this->createStub(HttpKernelInterface::class);
        $dispatcher->dispatch(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST), KernelEvents::REQUEST);
        self::assertInstanceOf(LegacyToken::class, $this->tokenStorage->getToken());
        self::assertSame('of the project', $this->tokenStorage->getToken()->getUserIdentifier());
        self::assertSame(20, $this->currentUserId);

        $dispatcher->dispatch(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response()), KernelEvents::RESPONSE);
        self::assertSame($token, $this->tokenStorage->getToken());
        self::assertSame($user, $token->getUser());
    }

    public function testATokenTakenAwayStaysAway(): void
    {
        $this->signInOnPlatform();
        $request = $this->request($this->session(['eZUserLoggedInID' => 20]));
        $listener = $this->listener();
        $kernel = $this->createStub(HttpKernelInterface::class);

        $listener->onKernelRequestAfterFirewall(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));
        $this->tokenStorage->setToken(null);
        $listener->onKernelResponse(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response()));

        self::assertNull($this->tokenStorage->getToken());
    }

    public function testBackAndForthBetweenBothSides(): void
    {
        $this->signInOnPlatform();
        $session = $this->session(['_security_ibexa' => 'token']);

        foreach ([1, 2] as $round) {
            $this->legacyMode = false;
            $this->currentUserId = self::EDITOR;
            $this->pageOfExponential($session);
            self::assertSame(self::EDITOR, $session->get('eZUserLoggedInID'), "Page of Exponential, round $round");

            $this->legacyMode = true;
            $this->currentUserId = self::ANONYMOUS;
            self::assertSame(self::ANONYMOUS, $this->userAtFirewall($this->request($session)), "legacy_mode, round $round");
            self::assertSame(['_security_ibexa' => 'token'], $session->all());
        }
    }

    public function testEachSideKeepsItsUser(): void
    {
        $this->signInOnPlatform();
        $session = $this->session(['_security_ibexa' => 'token']);

        $this->userAtFirewall($this->request($session));

        self::assertFalse($session->has('eZUserLoggedInID'));
        self::assertSame('token', $session->get('_security_ibexa'));
    }

    public function testEachSideKeepsItsUserAfterAPageOfExponential(): void
    {
        $this->signInOnPlatform();
        $session = $this->session(['_security_ibexa' => 'token']);

        $this->legacyMode = false;
        $this->pageOfExponential($session);
        self::assertSame(self::EDITOR, $session->get('eZUserLoggedInID'), 'The page is shown to the user of the Platform');

        $this->legacyMode = true;
        $this->currentUserId = self::ANONYMOUS;
        self::assertSame(self::ANONYMOUS, $this->userAtFirewall($this->request($session)));
        self::assertFalse($session->has('eZUserLoggedInID'));
        self::assertSame('token', $session->get('_security_ibexa'), 'The sign-in on the Platform stays');
    }

    public function testSignInInExponentialStaysAfterAPageInsideThePlatform(): void
    {
        $this->signInOnPlatform();
        $session = $this->session(['eZUserLoggedInID' => self::EDITOR, 'eZUserPasswordStamp' => 'stamp']);

        $this->legacyMode = false;
        $this->pageOfExponential($session);

        $this->legacyMode = true;
        $this->currentUserId = self::ANONYMOUS;
        self::assertSame(self::EDITOR, $this->userAtFirewall($this->request($session)));
        self::assertSame('stamp', $session->get('eZUserPasswordStamp'));
    }

    public function testAnotherSignInInExponentialAfterAPageInsideThePlatformStays(): void
    {
        $this->signInOnPlatform();
        $session = $this->session();

        $this->legacyMode = false;
        $this->pageOfExponential($session);
        $session->set('eZUserLoggedInID', 20);
        $session->set('eZUserPasswordStamp', 'stamp');

        $this->legacyMode = true;
        self::assertSame(20, $this->userAtFirewall($this->request($session)));
        self::assertSame('stamp', $session->get('eZUserPasswordStamp'));
    }

    public function testAnotherUserGetsValuesOfItsOwn(): void
    {
        $this->signInOnPlatform();
        $session = $this->session(['eZUserLoggedInID' => 20, 'eZUserPasswordStamp' => 'stamp', 'expUserSessionToken' => 'x']);

        $this->legacyMode = false;
        $this->pageOfExponential($session);

        self::assertSame(self::EDITOR, $session->get('eZUserLoggedInID'));
        self::assertFalse($session->has('eZUserPasswordStamp'));
        self::assertFalse($session->has('expUserSessionToken'));
    }

    public function testSignOutInExponentialEndsTheWholeSession(): void
    {
        $session = $this->session(['eZUserLoggedInID' => self::EDITOR, '_security_ibexa' => 'token']);
        $id = $session->getId();

        self::assertTrue($this->storage($this->request($session))->getSaveHandler()->destroy($id));

        self::assertSame([], $session->all());
        self::assertNotSame($id, $session->getId());
    }

    public function testSignOutInExponentialEndsTheSignInOnThePlatform(): void
    {
        $this->signInOnPlatform();
        $session = $this->session(['eZUserLoggedInID' => self::EDITOR]);
        $request = $this->request($session);
        $listener = $this->listener();
        $kernel = $this->createStub(HttpKernelInterface::class);

        $listener->onKernelRequestAfterFirewall(new RequestEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST));
        self::assertTrue($this->storage($request)->getSaveHandler()->destroy($session->getId()));
        $listener->onKernelResponse(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, new Response()));

        self::assertNull($this->tokenStorage->getToken(), 'The firewall has nothing to keep in the session that follows');
    }

    public function testTheEndOfAnotherSessionLeavesTheSignIn(): void
    {
        $this->signInOnPlatform();
        $session = $this->session(['eZUserLoggedInID' => self::EDITOR]);

        $this->storage($this->request($session))->getSaveHandler()->destroy('another');

        self::assertNotNull($this->tokenStorage->getToken());
        self::assertSame(self::EDITOR, $session->get('eZUserLoggedInID'));
    }

    public function testSignOutOnThePlatformEndsTheSignInInExponential(): void
    {
        $session = $this->session(['eZUserLoggedInID' => self::EDITOR, '_security_ibexa' => 'token']);
        $session->invalidate();

        self::assertSame(self::ANONYMOUS, $this->userAtFirewall($this->request($session)));
    }

    public function testSignInGetsANewSessionId(): void
    {
        $session = $this->session(['basket' => 1]);
        $id = $session->getId();

        self::assertTrue($this->storage($this->request($session))->regenerate(true));

        self::assertNotSame($id, $session->getId());
        self::assertSame(1, $session->get('basket'));
    }

    public function testRememberMeKeepsTheLifetimeOfExponential(): void
    {
        self::assertEqualsWithDelta(time() + 3600, $this->cookieAfterSignIn(['eZSessionCookieLifetime' => 3600])->getExpiresTime(), 5);
    }

    public function testWithoutRememberMeTheCookieEndsWithTheBrowser(): void
    {
        self::assertSame(0, $this->cookieAfterSignIn(['eZUserLoggedInID' => self::EDITOR])->getExpiresTime());
    }

    private function cookieAfterSignIn(array $attributes): Cookie
    {
        $request = $this->request($this->session($attributes));
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new SessionCookieListener());
        // What Symfony does with the session at the end of the request
        $dispatcher->addListener(KernelEvents::RESPONSE, static function (ResponseEvent $event): void {
            $session = $event->getRequest()->getSession();
            $session->save();
            $event->getResponse()->headers->setCookie(Cookie::create($session->getName(), $session->getId()));
        }, -1000);
        $event = new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, new Response());
        $dispatcher->dispatch($event, KernelEvents::RESPONSE);
        $cookies = $event->getResponse()->headers->getCookies();
        self::assertCount(1, $cookies);

        return $cookies[0];
    }

    private function session(array $attributes = [], string $name = 'IBX_SESSION_ID'): Session
    {
        $session = new Session(new MockArraySessionStorage($name));
        foreach ($attributes as $key => $value) {
            $session->set($key, $value);
        }

        return eZSession::$session = $session;
    }

    private function request(Session $session, bool $previous = true): Request
    {
        $request = new Request([], [], [], $previous ? [$session->getName() => 'id'] : []);
        $request->setSession($session);

        return $request;
    }

    private function storage(?Request $request): LegacyRequestSessionStorage
    {
        $requestStack = new RequestStack();
        if ($request !== null) {
            $requestStack->push($request);
        }

        return new LegacyRequestSessionStorage($requestStack, null, $this->tokenStorage);
    }

    private function sessionParameters(?Request $request): array
    {
        $requestStack = new RequestStack();
        if ($request !== null) {
            $requestStack->push($request);
        }
        $mapper = new SessionMapper(new LegacyRequestSessionStorage($requestStack), '_sf2_attributes');
        $mapper->setRequestStack($requestStack);
        $event = new PreBuildKernelEvent(new ParameterBag());
        $mapper->onBuildKernelHandler($event);

        return $event->getParameters()->get('session');
    }

    /**
     * The user the Platform's firewall (at priority 8) checks the access to the siteaccess for.
     */
    private function userAtFirewall(Request $request): int
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber($this->requestListener());
        $dispatcher->addSubscriber($this->listener());
        $userId = null;
        $dispatcher->addListener(KernelEvents::REQUEST, function () use (&$userId): void {
            $userId = $this->currentUserId;
        }, 8);
        $dispatcher->dispatch(
            new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST),
            KernelEvents::REQUEST
        );

        return $userId;
    }

    private function listener(): SharedSessionListener
    {
        return new SharedSessionListener($this->configResolver(), $this->repository(), $this->tokenStorage, fn () => $this->kernel());
    }

    private function requestListener(): RequestListener
    {
        return new RequestListener($this->configResolver(), $this->repository(), $this->tokenStorage);
    }

    private function signInOnPlatform(): void
    {
        $this->currentUserId = self::EDITOR;
        $this->tokenStorage->setToken(new UsernamePasswordToken(new InMemoryUser('editor', null), 'ibexa'));
    }

    /**
     * A page of Exponential in a siteaccess of the Platform.
     */
    private function pageOfExponential(Session $session): void
    {
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(true);
        $mapper = new Security($this->repository(), $this->configResolver(), $this->tokenStorage, $authorizationChecker);
        $mapper->onKernelBuilt(new PostBuildKernelEvent($this->kernel(), $this->createStub(\ezpWebBasedKernelHandler::class)));
    }

    private function kernel(): Kernel
    {
        return new Kernel($this->createStub(\ezpWebBasedKernelHandler::class), getcwd(), getcwd());
    }

    private function configResolver(): ConfigResolverInterface
    {
        $configResolver = $this->createStub(ConfigResolverInterface::class);
        $configResolver->method('getParameter')->willReturnCallback(fn (string $name) => $name === 'anonymous_user_id' ? self::ANONYMOUS : $this->legacyMode);

        return $configResolver;
    }

    private function repository(): Repository
    {
        $reference = $this->createStub(UserReference::class);
        $reference->method('getUserId')->willReturnCallback(fn (): int => $this->currentUserId);
        $permissionResolver = $this->createStub(PermissionResolver::class);
        $permissionResolver->method('getCurrentUserReference')->willReturn($reference);
        $permissionResolver->method('setCurrentUserReference')->willReturnCallback(function (UserReference $user): void {
            $this->currentUserId = $user->getUserId();
        });
        $userService = $this->createStub(UserService::class);
        $userService->method('loadUser')->willReturnCallback(function (int $id): APIUser {
            $user = $this->createStub(APIUser::class);
            $user->method('getUserId')->willReturn($id);

            return $user;
        });
        $repository = $this->createStub(Repository::class);
        $repository->method('getPermissionResolver')->willReturn($permissionResolver);
        $repository->method('getUserService')->willReturn($userService);

        return $repository;
    }
}
