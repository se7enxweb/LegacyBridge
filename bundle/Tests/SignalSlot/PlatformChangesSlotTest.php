<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Tests\SignalSlot;

use Doctrine\DBAL\Connection;
use eZ\Bundle\EzPublishLegacyBundle\Cache\LegacyCacheUpdater;
use eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChanges;
use eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChangesCollector;
use eZ\Bundle\EzPublishLegacyBundle\SignalSlot\PlatformChangesSlot;
use eZ\Publish\API\Repository\Values\Content\Trash\TrashItemDeleteResult;
use eZ\Publish\API\Repository\Values\Content\URLAlias;
use eZ\Publish\Core\Base\Exceptions\NotFoundException;
use eZ\Publish\Core\SignalSlot\Signal;
use eZ\Publish\SPI\Persistence\Content\Location;
use eZ\Publish\SPI\Persistence\Content\Location\Handler as LocationHandler;
use eZ\Publish\SPI\Persistence\Content\UrlAlias as PersistenceUrlAlias;
use eZ\Publish\SPI\Persistence\Content\UrlAlias\Handler as UrlAliasHandler;
use eZ\Publish\SPI\Persistence\Handler as PersistenceHandler;
use eZ\Publish\SPI\Persistence\User;
use eZ\Publish\SPI\Persistence\User\Handler as UserHandler;
use PHPUnit\Framework\TestCase;

class PlatformChangesSlotTest extends TestCase
{
    /**
     * @dataProvider provideSignals
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('provideSignals')]
    public function testChangesOfSignals(Signal $signal, array $expected): void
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
        (new PlatformChangesSlot(
            new PlatformChangesCollector($updater, $this->createMock(Connection::class), $legacyRootDir),
            $this->createPersistenceHandler()
        ))->receive($signal);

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

    public static function provideSignals(): iterable
    {
        $page = ['contentIds' => [120], 'searchContentIds' => [120]];
        $location = ['contentId' => 120, 'locationId' => 20, 'parentLocationId' => 10];
        $gone = $page + ['allContent' => true, 'removedLocationIds' => [20]];

        yield 'publish a version' => [new Signal\ContentService\PublishVersionSignal(['contentId' => 120]), $page];
        yield 'draft created' => [new Signal\ContentService\CreateContentDraftSignal(['contentId' => 120]), []];
        yield 'copy' => [new Signal\ContentService\CopyContentSignal(['srcContentId' => 1, 'dstContentId' => 120]), $page];
        yield 'metadata' => [new Signal\ContentService\UpdateContentMetadataSignal(['contentId' => 120]), $page];
        yield 'delete a version' => [new Signal\ContentService\DeleteVersionSignal(['contentId' => 120]), $page];
        yield 'delete a translation' => [new Signal\ContentService\DeleteTranslationSignal(['contentId' => 120]), $page];
        yield 'hide content' => [new Signal\ContentService\HideContentSignal(['contentId' => 120]), ['contentIdsWithSubtree' => [120]]];
        yield 'reveal content' => [new Signal\ContentService\RevealContentSignal(['contentId' => 120]), ['contentIdsWithSubtree' => [120]]];
        yield 'delete' => [new Signal\ContentService\DeleteContentSignal(['contentId' => 120, 'affectedLocationIds' => [20]]), $gone + ['rights' => true]];

        yield 'new location' => [new Signal\LocationService\CreateLocationSignal($location), $page + ['locationIds' => [10, 20], 'paths' => ['/1/10/20/']]];
        yield 'priority or sort order' => [new Signal\LocationService\UpdateLocationSignal($location), $page + ['locationIds' => [10, 20]]];
        yield 'remove a location' => [new Signal\LocationService\DeleteLocationSignal($location), $gone + ['paths' => ['/1/10/']]];
        yield 'hide a location' => [new Signal\LocationService\HideLocationSignal($location), ['subtreeLocationIds' => [20]]];
        yield 'unhide a location' => [new Signal\LocationService\UnhideLocationSignal($location), ['subtreeLocationIds' => [20]]];
        yield 'move' => [new Signal\LocationService\MoveSubtreeSignal(['locationId' => 20, 'oldParentLocationId' => 40, 'newParentLocationId' => 10]), [
            'subtreeLocationIds' => [20], 'movedLocationIds' => [20], 'locationIds' => [10, 40], 'paths' => ['/1/10/20/', '/1/40/'],
        ]];
        yield 'copy a subtree' => [new Signal\LocationService\CopySubtreeSignal(['subtreeId' => 1, 'targetNewSubtreeId' => 20, 'targetParentLocationId' => 10]), [
            'subtreeLocationIds' => [20], 'searchContentIds' => [120, 130], 'locationIds' => [10], 'paths' => ['/1/10/20/'],
        ]];
        yield 'swap' => [new Signal\LocationService\SwapLocationSignal([
            'content1Id' => 120, 'location1Id' => 20, 'parentLocation1Id' => 10, 'content2Id' => 150, 'location2Id' => 50, 'parentLocation2Id' => 40,
        ]), [
            'subtreeLocationIds' => [20, 50], 'movedLocationIds' => [20, 50], 'locationIds' => [10, 40], 'searchContentIds' => [120, 150], 'paths' => ['/1/10/20/', '/1/40/50/'],
        ]];

        yield 'trash' => [new Signal\TrashService\TrashSignal($location), $gone + ['paths' => ['/1/10/']]];
        yield 'recover from the trash' => [new Signal\TrashService\RecoverSignal(['contentId' => 120, 'newLocationId' => 20, 'newParentLocationId' => 10]), [
            'contentIds' => [120, 130], 'searchContentIds' => [120, 130], 'locationIds' => [10, 20], 'paths' => ['/1/10/20/'],
        ]];
        yield 'delete from the trash' => [
            new Signal\TrashService\DeleteTrashItemSignal(['trashItemDeleteResult' => new TrashItemDeleteResult(['contentId' => 120])]),
            ['searchContentIds' => [120]],
        ];

        yield 'section' => [new Signal\SectionService\AssignSectionSignal(['contentId' => 120, 'sectionId' => 3]), $page];
        yield 'section of a subtree' => [new Signal\SectionService\AssignSectionToSubtreeSignal(['locationId' => 20, 'sectionId' => 3]), ['subtreeLocationIds' => [20]]];
        yield 'section renamed' => [new Signal\SectionService\UpdateSectionSignal(['sectionId' => 3]), ['sectionIds' => [3]]];

        yield 'object state of a content' => [new Signal\ObjectStateService\SetContentStateSignal(['contentId' => 120]), $page];
        yield 'object state' => [new Signal\ObjectStateService\UpdateObjectStateSignal(), ['objectStates' => true]];
        yield 'object state deleted' => [new Signal\ObjectStateService\DeleteObjectStateSignal(), ['objectStates' => true, 'allContent' => true]];
        yield 'content type' => [new Signal\ContentTypeService\PublishContentTypeDraftSignal(), ['contentTypes' => true, 'allContent' => true]];
        yield 'draft of a content type' => [new Signal\ContentTypeService\UpdateContentTypeDraftSignal(), []];
        yield 'language' => [new Signal\LanguageService\CreateLanguageSignal(), ['languages' => true]];

        // a single user: nobody else's rights are read again
        $account = ['contentIds' => [160], 'searchContentIds' => [160], 'userIds' => [160]];
        $userLocation = ['contentId' => 160, 'locationId' => 60, 'parentLocationId' => 10];
        yield 'user created' => [new Signal\UserService\CreateUserSignal(['userId' => 160]), $account];
        yield 'user changed or disabled' => [new Signal\UserService\UpdateUserSignal(['userId' => 160]), $account];
        yield 'user deleted' => [new Signal\UserService\DeleteUserSignal(['userId' => 160, 'affectedLocationIds' => [60]]), $account + ['allContent' => true, 'removedLocationIds' => [60]]];
        yield 'location of a user' => [new Signal\LocationService\CreateLocationSignal($userLocation), $account + ['locationIds' => [10, 60]]];
        yield 'location of a user removed' => [new Signal\LocationService\DeleteLocationSignal($userLocation), $account + ['allContent' => true, 'removedLocationIds' => [60]]];
        yield 'user moved' => [new Signal\LocationService\MoveSubtreeSignal(['locationId' => 60, 'oldParentLocationId' => 40, 'newParentLocationId' => 10]), [
            'userIds' => [160], 'subtreeLocationIds' => [60], 'movedLocationIds' => [60], 'locationIds' => [10, 40],
        ]];
        $membership = ['userIds' => [160], 'searchContentIds' => [160], 'contentIds' => [120, 160]];
        yield 'user added to a group' => [new Signal\UserService\AssignUserToUserGroupSignal(['userId' => 160, 'userGroupId' => 120]), $membership];
        yield 'user taken out of a group' => [new Signal\UserService\UnAssignUserFromUserGroupSignal(['userId' => 160, 'userGroupId' => 120]), $membership];

        // a group: the rights of everyone in it
        yield 'user group deleted' => [new Signal\UserService\DeleteUserGroupSignal(['userGroupId' => 120, 'affectedLocationIds' => [20]]), $gone + ['rights' => true]];
        yield 'user group moved' => [new Signal\UserService\MoveUserGroupSignal(['userGroupId' => 120]), ['rights' => true]];
        foreach ([
            Signal\RoleService\AddPolicySignal::class,
            Signal\RoleService\AssignRoleToUserSignal::class,
            Signal\RoleService\AssignRoleToUserGroupSignal::class,
            Signal\RoleService\DeleteRoleSignal::class,
            Signal\RoleService\PublishRoleDraftSignal::class,
            Signal\RoleService\RemovePolicySignal::class,
            Signal\RoleService\RemoveRoleAssignmentSignal::class,
            Signal\RoleService\UnassignRoleFromUserSignal::class,
            Signal\RoleService\UnassignRoleFromUserGroupSignal::class,
            Signal\RoleService\UpdatePolicySignal::class,
        ] as $class) {
            yield $class => [new $class(), ['rights' => true]];
        }

        yield 'URL alias' => [new Signal\URLAliasService\CreateUrlAliasSignal(['urlAliasId' => '0-20']), ['locationIds' => [20]]];
        yield 'URL alias that is gone' => [new Signal\URLAliasService\CreateGlobalUrlAliasSignal(['urlAliasId' => '0-0']), []];
        yield 'URL aliases removed' => [
            new Signal\URLAliasService\RemoveAliasesSignal(['aliasList' => [new URLAlias(['type' => URLAlias::LOCATION, 'destination' => 20])]]),
            ['locationIds' => [20]],
        ];
        yield 'URL wildcard' => [new Signal\URLWildcardService\CreateSignal(), ['urlWildcards' => true]];
    }

    private function createPersistenceHandler(): PersistenceHandler
    {
        $locationHandler = $this->createMock(LocationHandler::class);
        $locationHandler->method('loadSubtreeIds')->willReturnCallback(static function ($locationId): array {
            return [20 => [20 => 120, 30 => 130], 50 => [50 => 150], 60 => [60 => 160]][$locationId];
        });
        $locationHandler->method('load')->willReturnCallback(static function ($locationId): Location {
            return new Location(['id' => $locationId, 'pathString' => [10 => '/1/10/', 20 => '/1/10/20/', 40 => '/1/40/', 50 => '/1/40/50/', 60 => '/1/10/60/'][$locationId]]);
        });
        $userHandler = $this->createMock(UserHandler::class);
        $userHandler->method('load')->willReturnCallback(static function ($userId): User {
            if ($userId !== 160) {
                throw new NotFoundException('user', $userId);
            }

            return new User();
        });
        $urlAliasHandler = $this->createMock(UrlAliasHandler::class);
        $urlAliasHandler->method('loadUrlAlias')->willReturnCallback(static function ($id): PersistenceUrlAlias {
            if ($id !== '0-20') {
                throw new NotFoundException('UrlAlias', $id);
            }

            return new PersistenceUrlAlias(['id' => $id, 'type' => PersistenceUrlAlias::LOCATION, 'destination' => 20]);
        });
        $persistenceHandler = $this->createMock(PersistenceHandler::class);
        $persistenceHandler->method('locationHandler')->willReturn($locationHandler);
        $persistenceHandler->method('userHandler')->willReturn($userHandler);
        $persistenceHandler->method('urlAliasHandler')->willReturn($urlAliasHandler);

        return $persistenceHandler;
    }
}
