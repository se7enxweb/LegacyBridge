<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\EventListener;

use eZ\Bundle\EzPublishLegacyBundle\Cache\LegacyCacheUpdater;
use eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChanges;
use eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChangesCollector;
use eZ\Bundle\EzPublishLegacyBundle\Cache\TransactionState;
use eZ\Bundle\EzPublishLegacyBundle\EventListener\PlatformChangesSubscriber;
use Ibexa\Contracts\Core\Persistence\Content\Handler as ContentHandler;
use Ibexa\Contracts\Core\Persistence\Content\Location as PersistenceLocation;
use Ibexa\Contracts\Core\Persistence\Content\Location\Handler as LocationHandler;
use Ibexa\Contracts\Core\Persistence\Content\Relation;
use Ibexa\Contracts\Core\Persistence\Handler as PersistenceHandler;
use Ibexa\Contracts\Core\Persistence\User;
use Ibexa\Contracts\Core\Persistence\User\Handler as UserHandler;
use Ibexa\Contracts\Core\Repository\Events;
use Ibexa\Contracts\Core\Repository\Values\Content\ContentInfo;
use Ibexa\Contracts\Core\Repository\Values\Content\Section;
use Ibexa\Contracts\Core\Repository\Values\Content\URLAlias;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\Repository\Values\Content\Content;
use Ibexa\Core\Repository\Values\Content\Location;
use Ibexa\Core\Repository\Values\Content\TrashItem;
use Ibexa\Core\Repository\Values\Content\VersionInfo;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * Location 20 (content 120) lies below location 10; below it is location 30 (content 130). Content 140 has a relation
 * to content 120. Location 60 (content 160) is a user in the group at location 10.
 */
class PlatformChangesSubscriberTest extends TestCase
{
    /**
     * @dataProvider provideEvents
     *
     * @param array<array{class-string, array<string, mixed>}> $events
     * @param array<string, mixed> $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideEvents')]
    public function testChangesOfEvents(array $events, array $expected): void
    {
        $legacyRootDir = sys_get_temp_dir() . '/platform_changes_' . getmypid();
        if (!is_dir($legacyRootDir . '/var/autoload')) {
            mkdir($legacyRootDir . '/var/autoload', 0777, true);
        }
        touch($legacyRootDir . '/var/autoload/ezp_extension.php');

        $changes = new PlatformChanges();
        $updater = $this->createMock(LegacyCacheUpdater::class);
        $updater->method('update')->willReturnCallback(static function (PlatformChanges $new) use ($changes): PlatformChanges {
            $changes->merge($new);

            return new PlatformChanges();
        });

        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new PlatformChangesSubscriber(
            new PlatformChangesCollector($updater, $this->createMock(TransactionState::class), $legacyRootDir),
            $this->createPersistenceHandler()
        ));
        foreach ($events as [$class, $values]) {
            $dispatcher->dispatch(self::createEvent($class, $values), $class);
        }

        $actual = [];
        foreach (get_object_vars($changes) as $name => $value) {
            if ($value === [] || $value === false) {
                continue;
            }
            $actual[$name] = \is_array($value) ? array_keys($value) : $value;
            if (\is_array($value)) {
                sort($actual[$name]);
            }
        }
        ksort($expected);
        ksort($actual);
        self::assertSame($expected, $actual);
    }

    public static function provideEvents(): iterable
    {
        $contentInfo = new ContentInfo(['id' => 120]);
        $location = new Location(['id' => 20, 'parentLocationId' => 10, 'pathString' => '/1/10/20/', 'contentInfo' => $contentInfo]);
        $other = new Location(['id' => 50, 'parentLocationId' => 40, 'pathString' => '/1/40/50/', 'contentInfo' => new ContentInfo(['id' => 150])]);
        $versionInfo = new VersionInfo(['contentInfo' => $contentInfo]);
        $content = new Content(['versionInfo' => $versionInfo]);
        $userInfo = new ContentInfo(['id' => 160]);
        $user = new \Ibexa\Core\Repository\Values\User\User(['content' => new Content(['versionInfo' => new VersionInfo(['contentInfo' => $userInfo])])]);
        $userLocation = new Location(['id' => 60, 'parentLocationId' => 10, 'pathString' => '/1/10/60/', 'contentInfo' => $userInfo]);
        $userGroup = new \Ibexa\Core\Repository\Values\User\UserGroup(['content' => new Content(['versionInfo' => new VersionInfo(['contentInfo' => new ContentInfo(['id' => 120])])])]);
        $section = new Section(['id' => 3]);

        $page = ['contentIds' => [120], 'searchContentIds' => [120]];
        $gone = [
            'contentIds' => [120, 130, 140],
            'searchContentIds' => [120, 130],
            'locationIds' => [10, 20, 30],
            'removedLocationIds' => [20, 30],
            'paths' => ['/1/10/20/'],
        ];

        yield 'publish a version' => [[[Events\Content\PublishVersionEvent::class, ['versionInfo' => $versionInfo]]], $page];
        yield 'copy' => [[[Events\Content\CopyContentEvent::class, ['content' => $content]]], $page];
        yield 'metadata' => [[[Events\Content\UpdateContentMetadataEvent::class, ['contentInfo' => $contentInfo]]], $page];
        yield 'delete a version' => [[[Events\Content\DeleteVersionEvent::class, ['versionInfo' => $versionInfo]]], $page];
        yield 'delete a translation' => [[[Events\Content\DeleteTranslationEvent::class, ['contentInfo' => $contentInfo]]], $page];
        yield 'hide content' => [[[Events\Content\HideContentEvent::class, ['contentInfo' => $contentInfo]]], ['contentIdsWithSubtree' => [120]]];
        yield 'reveal content' => [[[Events\Content\RevealContentEvent::class, ['contentInfo' => $contentInfo]]], ['contentIdsWithSubtree' => [120]]];
        yield 'delete' => [[
            [Events\Content\BeforeDeleteContentEvent::class, ['contentInfo' => $contentInfo]],
            [Events\Content\DeleteContentEvent::class, ['contentInfo' => $contentInfo]],
        ], $gone];
        yield 'a deletion that did not take place' => [[[Events\Content\BeforeDeleteContentEvent::class, ['contentInfo' => $contentInfo]]], []];

        yield 'new location' => [[[Events\Location\CreateLocationEvent::class, ['location' => $location]]], $page + ['locationIds' => [10, 20], 'paths' => ['/1/10/20/']]];
        yield 'priority or sort order' => [[[Events\Location\UpdateLocationEvent::class, ['location' => $location]]], $page + ['locationIds' => [10, 20]]];
        yield 'remove a location' => [[
            [Events\Location\BeforeDeleteLocationEvent::class, ['location' => $location]],
            [Events\Location\DeleteLocationEvent::class, ['location' => $location]],
        ], $gone];
        yield 'hide a location' => [[[Events\Location\HideLocationEvent::class, ['location' => $location]]], ['subtreeLocationIds' => [20]]];
        yield 'unhide a location' => [[[Events\Location\UnhideLocationEvent::class, ['location' => $location]]], ['subtreeLocationIds' => [20]]];
        yield 'move' => [[[Events\Location\MoveSubtreeEvent::class, ['location' => $location, 'newParentLocation' => $other]]], [
            'subtreeLocationIds' => [20], 'movedLocationIds' => [20], 'locationIds' => [10, 50], 'paths' => ['/1/10/20/', '/1/40/50/'],
        ]];
        yield 'copy a subtree' => [[[Events\Location\CopySubtreeEvent::class, ['location' => $location, 'targetParentLocation' => $other]]], [
            'subtreeLocationIds' => [20], 'searchContentIds' => [120, 130], 'locationIds' => [50], 'paths' => ['/1/10/20/'],
        ]];
        yield 'swap' => [[[Events\Location\SwapLocationEvent::class, ['location1' => $location, 'location2' => $other]]], [
            'subtreeLocationIds' => [20, 50], 'movedLocationIds' => [20, 50], 'locationIds' => [10, 40], 'searchContentIds' => [120, 150], 'paths' => ['/1/10/20/', '/1/40/50/'],
        ]];

        yield 'trash' => [[
            [Events\Trash\BeforeTrashEvent::class, ['location' => $location]],
            [Events\Trash\TrashEvent::class, ['location' => $location]],
        ], $gone];
        yield 'recover from the trash' => [[[Events\Trash\RecoverEvent::class, ['location' => $location]]], [
            'contentIds' => [120, 130], 'searchContentIds' => [120, 130], 'locationIds' => [10, 20], 'paths' => ['/1/10/20/'],
        ]];
        yield 'delete from the trash' => [[[Events\Trash\DeleteTrashItemEvent::class, ['trashItem' => new TrashItem(['contentInfo' => $contentInfo])]]], ['searchContentIds' => [120]]];

        yield 'section' => [[[Events\Section\AssignSectionEvent::class, ['contentInfo' => $contentInfo]]], $page];
        yield 'section of a subtree' => [[[Events\Section\AssignSectionToSubtreeEvent::class, ['location' => $location]]], ['subtreeLocationIds' => [20]]];
        yield 'section renamed' => [[[Events\Section\UpdateSectionEvent::class, ['section' => $section]]], ['sectionIds' => [3]]];

        yield 'object state of a content' => [[[Events\ObjectState\SetContentStateEvent::class, ['contentInfo' => $contentInfo]]], $page];
        yield 'object state' => [[[Events\ObjectState\UpdateObjectStateEvent::class, []]], ['objectStates' => true]];
        yield 'object state deleted' => [[[Events\ObjectState\DeleteObjectStateEvent::class, []]], ['objectStates' => true, 'allContent' => true]];
        yield 'content type' => [[[Events\ContentType\PublishContentTypeDraftEvent::class, []]], ['contentTypes' => true, 'allContent' => true]];
        yield 'language' => [[[Events\Language\CreateLanguageEvent::class, []]], ['languages' => true]];

        // a single user: nothing of the others is cleared
        $account = ['contentIds' => [160], 'searchContentIds' => [160], 'userIds' => [160]];
        yield 'user created' => [[[Events\User\CreateUserEvent::class, ['user' => $user]]], $account];
        yield 'user changed or disabled' => [[[Events\User\UpdateUserEvent::class, ['user' => $user]]], $account];
        yield 'user deleted' => [[
            [Events\User\BeforeDeleteUserEvent::class, ['user' => $user]],
            [Events\User\DeleteUserEvent::class, ['user' => $user]],
        ], $account + ['locationIds' => [10, 60], 'removedLocationIds' => [60]]];
        yield 'location of a user' => [[[Events\Location\CreateLocationEvent::class, ['location' => $userLocation]]], $account + ['locationIds' => [10, 60]]];
        yield 'location of a user removed' => [[
            [Events\Location\BeforeDeleteLocationEvent::class, ['location' => $userLocation]],
            [Events\Location\DeleteLocationEvent::class, ['location' => $userLocation]],
        ], $account + ['locationIds' => [10, 60], 'removedLocationIds' => [60]]];
        yield 'user recovered from the trash' => [[[Events\Trash\RecoverEvent::class, ['location' => $userLocation]]], $account + ['locationIds' => [10, 60]]];
        yield 'user moved' => [[[Events\Location\MoveSubtreeEvent::class, ['location' => $userLocation, 'newParentLocation' => $other]]], [
            'userIds' => [160], 'subtreeLocationIds' => [60], 'movedLocationIds' => [60], 'locationIds' => [10, 50],
        ]];
        $membership = ['userIds' => [160], 'searchContentIds' => [160], 'contentIds' => [120, 160]];
        yield 'user added to a group' => [[[Events\User\AssignUserToUserGroupEvent::class, ['user' => $user, 'userGroup' => $userGroup]]], $membership];
        yield 'user taken out of a group' => [[[Events\User\UnAssignUserFromUserGroupEvent::class, ['user' => $user, 'userGroup' => $userGroup]]], $membership];

        // a group: the rights of everyone in it
        yield 'user group deleted' => [[
            [Events\User\BeforeDeleteUserGroupEvent::class, ['userGroup' => $userGroup]],
            [Events\User\DeleteUserGroupEvent::class, ['userGroup' => $userGroup]],
        ], $gone + ['rights' => true]];
        yield 'user group moved' => [[[Events\User\MoveUserGroupEvent::class, []]], ['rights' => true]];
        foreach (['AssignRoleToUser', 'AssignRoleToUserGroup', 'RemoveRoleAssignment', 'PublishRoleDraft', 'DeleteRole', 'DeletePolicy'] as $name) {
            yield $name => [[['Ibexa\Contracts\Core\Repository\Events\Role\\' . $name . 'Event', []]], ['rights' => true]];
        }

        yield 'URL alias' => [[[Events\URLAlias\CreateUrlAliasEvent::class, ['location' => $location]]], ['contentIds' => [120]]];
        yield 'URL aliases removed' => [[[Events\URLAlias\RemoveAliasesEvent::class, ['aliasList' => [new URLAlias(['type' => URLAlias::LOCATION, 'destination' => 20])]]]], ['locationIds' => [20]]];
        yield 'URL wildcard' => [[[Events\URLWildcard\CreateEvent::class, []]], ['urlWildcards' => true]];
    }

    private function createPersistenceHandler(): PersistenceHandler
    {
        $locationHandler = $this->createMock(LocationHandler::class);
        $locationHandler->method('loadSubtreeIds')->willReturnCallback(static function ($locationId): array {
            return [20 => [20 => 120, 30 => 130], 50 => [50 => 150], 60 => [60 => 160]][$locationId];
        });
        $locationHandler->method('loadLocationsByContent')->willReturnCallback(static function ($contentId): array {
            $locationId = $contentId - 100;

            return [new PersistenceLocation(['id' => $locationId, 'parentId' => 10, 'pathString' => "/1/10/$locationId/", 'contentId' => $contentId])];
        });
        $userHandler = $this->createMock(UserHandler::class);
        $userHandler->method('load')->willReturnCallback(static function ($userId): User {
            if ($userId !== 160) {
                throw new NotFoundException('user', $userId);
            }

            return new User();
        });
        $contentHandler = $this->createMock(ContentHandler::class);
        $contentHandler->method('loadReverseRelations')->willReturnCallback(static function ($contentId): array {
            return $contentId === 120 ? [new Relation(['sourceContentId' => 140])] : [];
        });
        $persistenceHandler = $this->createMock(PersistenceHandler::class);
        $persistenceHandler->method('locationHandler')->willReturn($locationHandler);
        $persistenceHandler->method('userHandler')->willReturn($userHandler);
        $persistenceHandler->method('contentHandler')->willReturn($contentHandler);

        return $persistenceHandler;
    }

    /**
     * @param class-string $class
     * @param array<string, mixed> $values only what the subscriber reads
     */
    private static function createEvent(string $class, array $values): object
    {
        $reflection = new ReflectionClass($class);
        $event = $reflection->newInstanceWithoutConstructor();
        foreach ($values as $name => $value) {
            $reflection->getProperty($name)->setValue($event, $value);
        }

        return $event;
    }
}
