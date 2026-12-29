<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\SignalSlot;

use eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChanges;
use eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChangesCollector;
use eZ\Publish\API\Repository\Exceptions\NotFoundException;
use eZ\Publish\API\Repository\Values\Content\URLAlias;
use eZ\Publish\Core\SignalSlot\Signal;
use eZ\Publish\Core\SignalSlot\Signal\ContentService;
use eZ\Publish\Core\SignalSlot\Signal\ContentTypeService;
use eZ\Publish\Core\SignalSlot\Signal\LanguageService;
use eZ\Publish\Core\SignalSlot\Signal\LocationService;
use eZ\Publish\Core\SignalSlot\Signal\ObjectStateService;
use eZ\Publish\Core\SignalSlot\Signal\RoleService;
use eZ\Publish\Core\SignalSlot\Signal\SectionService;
use eZ\Publish\Core\SignalSlot\Signal\TrashService;
use eZ\Publish\Core\SignalSlot\Signal\URLAliasService;
use eZ\Publish\Core\SignalSlot\Signal\URLWildcardService;
use eZ\Publish\Core\SignalSlot\Signal\UserService;
use eZ\Publish\Core\SignalSlot\Slot;
use eZ\Publish\SPI\Persistence\Handler as PersistenceHandler;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Collects what is changed through the Platform's API, for the caches and the search index of Exponential.
 *
 * Changes made in Exponential's own admin do not come here: it does not use the Platform's API.
 *
 * @internal
 */
class PlatformChangesSlot extends Slot implements EventSubscriberInterface
{
    /** What the signals of these services say to more than one of the methods below */
    private const CONTENT = [
        ContentService\PublishVersionSignal::class,
        ContentService\DeleteTranslationSignal::class,
        ContentService\DeleteVersionSignal::class,
        ContentService\UpdateContentMetadataSignal::class,
        ObjectStateService\SetContentStateSignal::class,
        SectionService\AssignSectionSignal::class,
    ];

    private const CONTENT_TYPES = [
        ContentTypeService\AssignContentTypeGroupSignal::class,
        ContentTypeService\CopyContentTypeSignal::class,
        ContentTypeService\CreateContentTypeGroupSignal::class,
        ContentTypeService\DeleteContentTypeSignal::class,
        ContentTypeService\DeleteContentTypeGroupSignal::class,
        ContentTypeService\PublishContentTypeDraftSignal::class,
        ContentTypeService\UnassignContentTypeGroupSignal::class,
        ContentTypeService\UpdateContentTypeGroupSignal::class,
    ];

    private const LANGUAGES = [
        LanguageService\CreateLanguageSignal::class,
        LanguageService\DeleteLanguageSignal::class,
        LanguageService\DisableLanguageSignal::class,
        LanguageService\EnableLanguageSignal::class,
        LanguageService\UpdateLanguageNameSignal::class,
    ];

    private const OBJECT_STATES = [
        ObjectStateService\CreateObjectStateSignal::class,
        ObjectStateService\CreateObjectStateGroupSignal::class,
        ObjectStateService\DeleteObjectStateSignal::class,
        ObjectStateService\DeleteObjectStateGroupSignal::class,
        ObjectStateService\SetPriorityOfObjectStateSignal::class,
        ObjectStateService\UpdateObjectStateSignal::class,
        ObjectStateService\UpdateObjectStateGroupSignal::class,
    ];

    private const RIGHTS = [
        RoleService\AddPolicySignal::class,
        RoleService\AssignRoleToUserSignal::class,
        RoleService\AssignRoleToUserGroupSignal::class,
        RoleService\DeleteRoleSignal::class,
        RoleService\PublishRoleDraftSignal::class,
        RoleService\RemovePolicySignal::class,
        RoleService\RemoveRoleAssignmentSignal::class,
        RoleService\UnassignRoleFromUserSignal::class,
        RoleService\UnassignRoleFromUserGroupSignal::class,
        RoleService\UpdatePolicySignal::class,
        RoleService\UpdateRoleSignal::class,
        UserService\MoveUserGroupSignal::class,
    ];

    /** @var \eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChangesCollector */
    private $collector;

    /** @var \eZ\Publish\SPI\Persistence\Handler */
    private $persistenceHandler;

    public function __construct(PlatformChangesCollector $collector, PersistenceHandler $persistenceHandler)
    {
        $this->collector = $collector;
        $this->persistenceHandler = $persistenceHandler;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // what waited for a transaction opened outside the repository or for Exponential itself, and what failed
            KernelEvents::RESPONSE => ['flush', -1000],
            KernelEvents::TERMINATE => ['finish', 1000],
            ConsoleEvents::TERMINATE => ['finish', 1000],
            'Symfony\Component\Messenger\Event\WorkerMessageHandledEvent' => ['finish', 1000],
            'Symfony\Component\Messenger\Event\WorkerMessageFailedEvent' => ['finish', 1000],
        ];
    }

    public function flush(): void
    {
        $this->collector->flush();
    }

    public function finish(): void
    {
        $this->collector->finish();
    }

    public function receive(Signal $signal)
    {
        $changes = new PlatformChanges();
        $class = \get_class($signal);

        if (\in_array($class, self::CONTENT, true)) {
            $this->addContent($changes, (int)$signal->contentId);
        } elseif (\in_array($class, self::CONTENT_TYPES, true)) {
            $changes->contentTypes = true;
            // as when Exponential stores a class
            $changes->allContent = true;
        } elseif (\in_array($class, self::LANGUAGES, true)) {
            $changes->languages = true;
        } elseif (\in_array($class, self::OBJECT_STATES, true)) {
            $changes->objectStates = true;
            // the content that had a deleted state has another state now
            $changes->allContent = $signal instanceof ObjectStateService\DeleteObjectStateSignal
                || $signal instanceof ObjectStateService\DeleteObjectStateGroupSignal;
        } elseif (\in_array($class, self::RIGHTS, true)) {
            $changes->rights = true;
        } else {
            $this->collectContent($changes, $signal);
            $this->collectLocations($changes, $signal);
            $this->collectUsers($changes, $signal);
            $this->collectOthers($changes, $signal);
        }

        if (!$changes->isEmpty()) {
            $this->collector->add($changes);
        }
    }

    private function collectContent(PlatformChanges $changes, Signal $signal): void
    {
        if ($signal instanceof ContentService\CopyContentSignal) {
            $this->addContent($changes, (int)$signal->dstContentId);
        } elseif ($signal instanceof ContentService\HideContentSignal || $signal instanceof ContentService\RevealContentSignal) {
            $changes->contentIdsWithSubtree[(int)$signal->contentId] = true;
        } elseif ($signal instanceof ContentService\DeleteContentSignal) {
            $this->addRemoval($changes, (int)$signal->contentId, $signal->affectedLocationIds);
            // nothing tells any more whether it was a user group
            $changes->rights = true;
        }
    }

    private function collectLocations(PlatformChanges $changes, Signal $signal): void
    {
        if ($signal instanceof LocationService\CreateLocationSignal) {
            $this->addContent($changes, (int)$signal->contentId);
            $changes->locationIds = [(int)$signal->locationId => true, (int)$signal->parentLocationId => true];
            $this->addPath($changes, (int)$signal->locationId, [(int)$signal->contentId => true]);
        } elseif ($signal instanceof LocationService\UpdateLocationSignal) {
            $this->addContent($changes, (int)$signal->contentId);
            $changes->locationIds = [(int)$signal->locationId => true, (int)$signal->parentLocationId => true];
        } elseif (
            $signal instanceof LocationService\HideLocationSignal
            || $signal instanceof LocationService\UnhideLocationSignal
            || $signal instanceof SectionService\AssignSectionToSubtreeSignal
        ) {
            $changes->subtreeLocationIds[(int)$signal->locationId] = true;
        } elseif ($signal instanceof LocationService\CopySubtreeSignal) {
            $locationId = (int)$signal->targetNewSubtreeId;
            $changes->subtreeLocationIds[$locationId] = true;
            $changes->locationIds[(int)$signal->targetParentLocationId] = true;
            $changes->searchContentIds = $this->loadSubtreeContentIds($locationId);
            $this->addPath($changes, $locationId, $changes->searchContentIds);
        } elseif ($signal instanceof LocationService\MoveSubtreeSignal) {
            $this->addMove($changes, (int)$signal->locationId);
            $changes->locationIds[(int)$signal->oldParentLocationId] = true;
            $changes->locationIds[(int)$signal->newParentLocationId] = true;
            if ($changes->paths !== []) {
                $changes->paths[$this->loadPath((int)$signal->oldParentLocationId)] = true;
            }
        } elseif ($signal instanceof LocationService\SwapLocationSignal) {
            $this->addMove($changes, (int)$signal->location1Id);
            $this->addMove($changes, (int)$signal->location2Id);
            $changes->locationIds = [(int)$signal->parentLocation1Id => true, (int)$signal->parentLocation2Id => true];
            $changes->searchContentIds = [(int)$signal->content1Id => true, (int)$signal->content2Id => true];
        } elseif ($signal instanceof LocationService\DeleteLocationSignal || $signal instanceof TrashService\TrashSignal) {
            $this->addRemoval($changes, (int)$signal->contentId, [(int)$signal->locationId]);
            if ($this->isUser((int)$signal->contentId)) {
                $changes->userIds[(int)$signal->contentId] = true;
            } else {
                $changes->paths[$this->loadPath((int)$signal->parentLocationId)] = true;
            }
        } elseif ($signal instanceof TrashService\RecoverSignal) {
            $locationId = (int)$signal->newLocationId;
            $changes->contentIds = $this->loadSubtreeContentIds($locationId) + [(int)$signal->contentId => true];
            $changes->searchContentIds = $changes->contentIds;
            $changes->locationIds = [$locationId => true, (int)$signal->newParentLocationId => true];
            $this->addPath($changes, $locationId, $changes->contentIds);
        }
    }

    private function collectUsers(PlatformChanges $changes, Signal $signal): void
    {
        if ($signal instanceof UserService\CreateUserSignal || $signal instanceof UserService\UpdateUserSignal) {
            $this->addContent($changes, (int)$signal->userId);
            $changes->userIds[(int)$signal->userId] = true;
        } elseif ($signal instanceof UserService\DeleteUserSignal) {
            $this->addRemoval($changes, (int)$signal->userId, $signal->affectedLocationIds);
            $changes->userIds[(int)$signal->userId] = true;
        } elseif ($signal instanceof UserService\CreateUserGroupSignal || $signal instanceof UserService\UpdateUserGroupSignal) {
            $this->addContent($changes, (int)$signal->userGroupId);
        } elseif ($signal instanceof UserService\DeleteUserGroupSignal) {
            $this->addRemoval($changes, (int)$signal->userGroupId, $signal->affectedLocationIds);
            $changes->rights = true;
        } elseif ($signal instanceof UserService\AssignUserToUserGroupSignal || $signal instanceof UserService\UnAssignUserFromUserGroupSignal) {
            $this->addContent($changes, (int)$signal->userId);
            $changes->userIds[(int)$signal->userId] = true;
            // the group lists its members
            $changes->contentIds[(int)$signal->userGroupId] = true;
        }
    }

    private function collectOthers(PlatformChanges $changes, Signal $signal): void
    {
        if ($signal instanceof SectionService\UpdateSectionSignal || $signal instanceof SectionService\DeleteSectionSignal) {
            $changes->sectionIds[(int)$signal->sectionId] = true;
        } elseif ($signal instanceof TrashService\DeleteTrashItemSignal && $signal->trashItemDeleteResult !== null) {
            $changes->searchContentIds[(int)$signal->trashItemDeleteResult->contentId] = true;
        } elseif ($signal instanceof URLAliasService\CreateUrlAliasSignal || $signal instanceof URLAliasService\CreateGlobalUrlAliasSignal) {
            try {
                $this->addUrlAlias($changes, $this->persistenceHandler->urlAliasHandler()->loadUrlAlias($signal->urlAliasId));
            } catch (NotFoundException $e) {
                // removed again already
            }
        } elseif ($signal instanceof URLAliasService\RemoveAliasesSignal) {
            foreach ($signal->aliasList as $alias) {
                $this->addUrlAlias($changes, $alias);
            }
        } elseif ($signal instanceof URLWildcardService\CreateSignal || $signal instanceof URLWildcardService\RemoveSignal) {
            $changes->urlWildcards = true;
        }
    }

    private function addContent(PlatformChanges $changes, int $contentId): void
    {
        $changes->contentIds[$contentId] = true;
        $changes->searchContentIds[$contentId] = true;
    }

    /**
     * The signal comes after the removal: which pages have shown the content can no longer be read, so all are cleared.
     *
     * @param int[] $locationIds
     */
    private function addRemoval(PlatformChanges $changes, int $contentId, array $locationIds): void
    {
        $this->addContent($changes, $contentId);
        $changes->allContent = true;
        foreach ($locationIds as $locationId) {
            $changes->removedLocationIds[(int)$locationId] = true;
        }
    }

    private function addMove(PlatformChanges $changes, int $locationId): void
    {
        $changes->subtreeLocationIds[$locationId] = true;
        $changes->movedLocationIds[$locationId] = true;
        $this->addPath($changes, $locationId, $this->loadSubtreeContentIds($locationId));
    }

    /**
     * @param \eZ\Publish\SPI\Persistence\Content\UrlAlias|\eZ\Publish\API\Repository\Values\Content\URLAlias $alias
     */
    private function addUrlAlias(PlatformChanges $changes, $alias): void
    {
        if ((int)$alias->type === URLAlias::LOCATION) {
            $changes->locationIds[(int)$alias->destination] = true;
        }
    }

    /**
     * A user who comes, goes or moves has other rights; a user group concerns everyone in it, so its path is noted.
     *
     * @param array<int, true> $contentIds everything at the location and below it
     */
    private function addPath(PlatformChanges $changes, int $locationId, array $contentIds): void
    {
        $contentId = (int)key($contentIds);
        if (\count($contentIds) === 1 && $this->isUser($contentId)) {
            $changes->userIds[$contentId] = true;
        } else {
            $changes->paths[$this->loadPath($locationId)] = true;
        }
    }

    private function isUser(int $contentId): bool
    {
        try {
            $this->persistenceHandler->userHandler()->load($contentId);

            return true;
        } catch (NotFoundException $e) {
            return false;
        }
    }

    private function loadPath(int $locationId): string
    {
        try {
            return $this->persistenceHandler->locationHandler()->load($locationId)->pathString;
        } catch (NotFoundException $e) {
            // gone as well, with a signal of its own
            return '';
        }
    }

    /**
     * @return array<int, true>
     */
    private function loadSubtreeContentIds(int $locationId): array
    {
        return array_fill_keys(array_map('intval', $this->persistenceHandler->locationHandler()->loadSubtreeIds($locationId)), true);
    }
}
