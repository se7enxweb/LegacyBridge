<?php

/**
 * @copyright Copyright (C) 2026 7x (se7enx.com). All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Publish\Core\MVC\Legacy\Session;

use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * Tells a user the Platform signed in from one who signed in on Exponential's own page.
 *
 * Both sides use one session. For a page of Exponential inside a siteaccess of the Platform the bridge sets the
 * Platform's user there. In legacy_mode the user comes from Exponential, so each side keeps a user of its own.
 */
final class PlatformSignIn
{
    /** The user in Exponential's session variables */
    public const USER_KEY = 'eZUserLoggedInID';

    /** Session variable: the id of the user the Platform set there */
    public const SESSION_KEY = 'ezpublish_legacy.platform_user';

    /** What Exponential keeps about a sign-in, next to the user */
    public const SIGN_IN_KEYS = ['eZUserPasswordStamp', 'expAuthTime', 'expUserSessionToken'];

    /**
     * Removes the user the Platform has set. A user who signed in in Exponential stays.
     */
    public static function remove(SessionInterface $session): void
    {
        if (!$session->has(self::SESSION_KEY)) {
            return;
        }

        if ((int)$session->get(self::USER_KEY) === (int)$session->get(self::SESSION_KEY)) {
            foreach ([self::USER_KEY, ...self::SIGN_IN_KEYS] as $key) {
                $session->remove($key);
            }
        }
        $session->remove(self::SESSION_KEY);
    }
}
