<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\EventListener;

use eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChanges;
use eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChangesCollector;
use eZ\Publish\SPI\Persistence\Handler as PersistenceHandler;
use eZ\Publish\API\Repository\Events\Content\BeforeDeleteContentEvent;
use eZ\Publish\API\Repository\Events\Content\CopyContentEvent;
use eZ\Publish\API\Repository\Events\Content\DeleteContentEvent;
use eZ\Publish\API\Repository\Events\Content\DeleteTranslationEvent;
use eZ\Publish\API\Repository\Events\Content\DeleteVersionEvent;
use eZ\Publish\API\Repository\Events\Content\HideContentEvent;
use eZ\Publish\API\Repository\Events\Content\PublishVersionEvent;
use eZ\Publish\API\Repository\Events\Content\RevealContentEvent;
use eZ\Publish\API\Repository\Events\Content\UpdateContentMetadataEvent;
use eZ\Publish\API\Repository\Events\ContentType\AssignContentTypeGroupEvent;
use eZ\Publish\API\Repository\Events\ContentType\CopyContentTypeEvent;
use eZ\Publish\API\Repository\Events\ContentType\CreateContentTypeGroupEvent;
use eZ\Publish\API\Repository\Events\ContentType\DeleteContentTypeEvent;
use eZ\Publish\API\Repository\Events\ContentType\DeleteContentTypeGroupEvent;
use eZ\Publish\API\Repository\Events\ContentType\PublishContentTypeDraftEvent;
use eZ\Publish\API\Repository\Events\ContentType\UnassignContentTypeGroupEvent;
use eZ\Publish\API\Repository\Events\ContentType\UpdateContentTypeGroupEvent;
use eZ\Publish\API\Repository\Events\Language\CreateLanguageEvent;
use eZ\Publish\API\Repository\Events\Language\DeleteLanguageEvent;
use eZ\Publish\API\Repository\Events\Language\DisableLanguageEvent;
use eZ\Publish\API\Repository\Events\Language\EnableLanguageEvent;
use eZ\Publish\API\Repository\Events\Language\UpdateLanguageNameEvent;
use eZ\Publish\API\Repository\Events\Location\BeforeDeleteLocationEvent;
use eZ\Publish\API\Repository\Events\Location\CopySubtreeEvent;
use eZ\Publish\API\Repository\Events\Location\CreateLocationEvent;
use eZ\Publish\API\Repository\Events\Location\DeleteLocationEvent;
use eZ\Publish\API\Repository\Events\Location\HideLocationEvent;
use eZ\Publish\API\Repository\Events\Location\MoveSubtreeEvent;
use eZ\Publish\API\Repository\Events\Location\SwapLocationEvent;
use eZ\Publish\API\Repository\Events\Location\UnhideLocationEvent;
use eZ\Publish\API\Repository\Events\Location\UpdateLocationEvent;
use eZ\Publish\API\Repository\Events\ObjectState\CreateObjectStateEvent;
use eZ\Publish\API\Repository\Events\ObjectState\CreateObjectStateGroupEvent;
use eZ\Publish\API\Repository\Events\ObjectState\DeleteObjectStateEvent;
use eZ\Publish\API\Repository\Events\ObjectState\DeleteObjectStateGroupEvent;
use eZ\Publish\API\Repository\Events\ObjectState\SetContentStateEvent;
use eZ\Publish\API\Repository\Events\ObjectState\SetPriorityOfObjectStateEvent;
use eZ\Publish\API\Repository\Events\ObjectState\UpdateObjectStateEvent;
use eZ\Publish\API\Repository\Events\ObjectState\UpdateObjectStateGroupEvent;
use eZ\Publish\API\Repository\Events\Role\AssignRoleToUserEvent;
use eZ\Publish\API\Repository\Events\Role\AssignRoleToUserGroupEvent;
use eZ\Publish\API\Repository\Events\Role\CopyRoleEvent;
use eZ\Publish\API\Repository\Events\Role\DeletePolicyEvent;
use eZ\Publish\API\Repository\Events\Role\DeleteRoleEvent;
use eZ\Publish\API\Repository\Events\Role\PublishRoleDraftEvent;
use eZ\Publish\API\Repository\Events\Role\RemoveRoleAssignmentEvent;
use eZ\Publish\API\Repository\Events\Section\AssignSectionEvent;
use eZ\Publish\API\Repository\Events\Section\AssignSectionToSubtreeEvent;
use eZ\Publish\API\Repository\Events\Section\DeleteSectionEvent;
use eZ\Publish\API\Repository\Events\Section\UpdateSectionEvent;
use eZ\Publish\API\Repository\Events\Trash\BeforeTrashEvent;
use eZ\Publish\API\Repository\Events\Trash\DeleteTrashItemEvent;
use eZ\Publish\API\Repository\Events\Trash\RecoverEvent;
use eZ\Publish\API\Repository\Events\Trash\TrashEvent;
use eZ\Publish\API\Repository\Events\URLAlias\CreateGlobalUrlAliasEvent;
use eZ\Publish\API\Repository\Events\URLAlias\CreateUrlAliasEvent;
use eZ\Publish\API\Repository\Events\URLAlias\RemoveAliasesEvent;
use eZ\Publish\API\Repository\Events\URLWildcard\CreateEvent as CreateUrlWildcardEvent;
use eZ\Publish\API\Repository\Events\URLWildcard\RemoveEvent as RemoveUrlWildcardEvent;
use eZ\Publish\API\Repository\Events\URLWildcard\UpdateEvent as UpdateUrlWildcardEvent;
use eZ\Publish\API\Repository\Events\User\AssignUserToUserGroupEvent;
use eZ\Publish\API\Repository\Events\User\BeforeDeleteUserEvent;
use eZ\Publish\API\Repository\Events\User\BeforeDeleteUserGroupEvent;
use eZ\Publish\API\Repository\Events\User\CreateUserEvent;
use eZ\Publish\API\Repository\Events\User\CreateUserGroupEvent;
use eZ\Publish\API\Repository\Events\User\DeleteUserEvent;
use eZ\Publish\API\Repository\Events\User\DeleteUserGroupEvent;
use eZ\Publish\API\Repository\Events\User\MoveUserGroupEvent;
use eZ\Publish\API\Repository\Events\User\UnAssignUserFromUserGroupEvent;
use eZ\Publish\API\Repository\Events\User\UpdateUserEvent;
use eZ\Publish\API\Repository\Events\User\UpdateUserGroupEvent;
use eZ\Publish\API\Repository\Events\User\UpdateUserPasswordEvent;
use eZ\Publish\API\Repository\Exceptions\NotFoundException;
use eZ\Publish\API\Repository\Values\Content\Location;
use eZ\Publish\API\Repository\Values\Content\URLAlias;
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
class PlatformChangesSubscriber implements EventSubscriberInterface
{
    /** Before the Platform clears its HTTP cache, whose pages may be built from Exponential's caches */
    private const PRIORITY = 100;

    /** @var \eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChangesCollector */
    private $collector;

    /** @var \eZ\Publish\SPI\Persistence\Handler */
    private $persistenceHandler;

    /** @var int */
    private $limit;

    /** @var array<string, \eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChanges> what is about to be removed */
    private $removals = [];

    public function __construct(PlatformChangesCollector $collector, PersistenceHandler $persistenceHandler, int $limit = 100)
    {
        $this->collector = $collector;
        $this->persistenceHandler = $persistenceHandler;
        $this->limit = $limit;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            BeforeDeleteContentEvent::class => ['beforeDeleteContent', self::PRIORITY],
            CopyContentEvent::class => ['onCopyContent', self::PRIORITY],
            DeleteContentEvent::class => ['onDeleteContent', self::PRIORITY],
            DeleteTranslationEvent::class => ['onContentChange', self::PRIORITY],
            DeleteVersionEvent::class => ['onContentChange', self::PRIORITY],
            HideContentEvent::class => ['onContentVisibility', self::PRIORITY],
            PublishVersionEvent::class => ['onPublishVersion', self::PRIORITY],
            RevealContentEvent::class => ['onContentVisibility', self::PRIORITY],
            UpdateContentMetadataEvent::class => ['onContentChange', self::PRIORITY],
            AssignContentTypeGroupEvent::class => ['onContentTypeChange', self::PRIORITY],
            CopyContentTypeEvent::class => ['onContentTypeChange', self::PRIORITY],
            CreateContentTypeGroupEvent::class => ['onContentTypeChange', self::PRIORITY],
            DeleteContentTypeEvent::class => ['onContentTypeChange', self::PRIORITY],
            DeleteContentTypeGroupEvent::class => ['onContentTypeChange', self::PRIORITY],
            PublishContentTypeDraftEvent::class => ['onContentTypeChange', self::PRIORITY],
            UnassignContentTypeGroupEvent::class => ['onContentTypeChange', self::PRIORITY],
            UpdateContentTypeGroupEvent::class => ['onContentTypeChange', self::PRIORITY],
            CreateLanguageEvent::class => ['onLanguageChange', self::PRIORITY],
            DeleteLanguageEvent::class => ['onLanguageChange', self::PRIORITY],
            DisableLanguageEvent::class => ['onLanguageChange', self::PRIORITY],
            EnableLanguageEvent::class => ['onLanguageChange', self::PRIORITY],
            UpdateLanguageNameEvent::class => ['onLanguageChange', self::PRIORITY],
            BeforeDeleteLocationEvent::class => ['beforeRemoveLocation', self::PRIORITY],
            CopySubtreeEvent::class => ['onCopySubtree', self::PRIORITY],
            CreateLocationEvent::class => ['onLocationChange', self::PRIORITY],
            DeleteLocationEvent::class => ['onRemoveLocation', self::PRIORITY],
            HideLocationEvent::class => ['onSubtreeChange', self::PRIORITY],
            MoveSubtreeEvent::class => ['onMoveSubtree', self::PRIORITY],
            SwapLocationEvent::class => ['onSwapLocation', self::PRIORITY],
            UnhideLocationEvent::class => ['onSubtreeChange', self::PRIORITY],
            UpdateLocationEvent::class => ['onLocationChange', self::PRIORITY],
            CreateObjectStateEvent::class => ['onObjectStateChange', self::PRIORITY],
            CreateObjectStateGroupEvent::class => ['onObjectStateChange', self::PRIORITY],
            DeleteObjectStateEvent::class => ['onDeleteObjectState', self::PRIORITY],
            DeleteObjectStateGroupEvent::class => ['onDeleteObjectState', self::PRIORITY],
            SetContentStateEvent::class => ['onContentChange', self::PRIORITY],
            SetPriorityOfObjectStateEvent::class => ['onObjectStateChange', self::PRIORITY],
            UpdateObjectStateEvent::class => ['onObjectStateChange', self::PRIORITY],
            UpdateObjectStateGroupEvent::class => ['onObjectStateChange', self::PRIORITY],
            AssignRoleToUserEvent::class => ['onRightsChange', self::PRIORITY],
            AssignRoleToUserGroupEvent::class => ['onRightsChange', self::PRIORITY],
            CopyRoleEvent::class => ['onRightsChange', self::PRIORITY],
            DeletePolicyEvent::class => ['onRightsChange', self::PRIORITY],
            DeleteRoleEvent::class => ['onRightsChange', self::PRIORITY],
            PublishRoleDraftEvent::class => ['onRightsChange', self::PRIORITY],
            RemoveRoleAssignmentEvent::class => ['onRightsChange', self::PRIORITY],
            AssignSectionEvent::class => ['onContentChange', self::PRIORITY],
            AssignSectionToSubtreeEvent::class => ['onSubtreeChange', self::PRIORITY],
            DeleteSectionEvent::class => ['onUpdateSection', self::PRIORITY],
            UpdateSectionEvent::class => ['onUpdateSection', self::PRIORITY],
            BeforeTrashEvent::class => ['beforeRemoveLocation', self::PRIORITY],
            DeleteTrashItemEvent::class => ['onDeleteTrashItem', self::PRIORITY],
            RecoverEvent::class => ['onLocationChange', self::PRIORITY],
            TrashEvent::class => ['onRemoveLocation', self::PRIORITY],
            CreateGlobalUrlAliasEvent::class => ['onUrlAliasesChange', self::PRIORITY],
            CreateUrlAliasEvent::class => ['onCreateUrlAlias', self::PRIORITY],
            RemoveAliasesEvent::class => ['onUrlAliasesChange', self::PRIORITY],
            CreateUrlWildcardEvent::class => ['onUrlWildcardChange', self::PRIORITY],
            RemoveUrlWildcardEvent::class => ['onUrlWildcardChange', self::PRIORITY],
            UpdateUrlWildcardEvent::class => ['onUrlWildcardChange', self::PRIORITY],
            AssignUserToUserGroupEvent::class => ['onUserGroupMembership', self::PRIORITY],
            BeforeDeleteUserEvent::class => ['beforeDeleteUser', self::PRIORITY],
            BeforeDeleteUserGroupEvent::class => ['beforeDeleteUserGroup', self::PRIORITY],
            CreateUserEvent::class => ['onUserChange', self::PRIORITY],
            CreateUserGroupEvent::class => ['onUserGroupChange', self::PRIORITY],
            DeleteUserEvent::class => ['onDeleteUser', self::PRIORITY],
            DeleteUserGroupEvent::class => ['onDeleteUserGroup', self::PRIORITY],
            MoveUserGroupEvent::class => ['onRightsChange', self::PRIORITY],
            UnAssignUserFromUserGroupEvent::class => ['onUserGroupMembership', self::PRIORITY],
            UpdateUserEvent::class => ['onUserChange', self::PRIORITY],
            UpdateUserGroupEvent::class => ['onUserGroupChange', self::PRIORITY],
            UpdateUserPasswordEvent::class => ['onUserChange', self::PRIORITY],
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

    public function onPublishVersion(PublishVersionEvent $event): void
    {
        $this->addContent($event->getVersionInfo()->getContentInfo()->id);
    }

    public function onCopyContent(CopyContentEvent $event): void
    {
        $this->addContent($event->getContent()->id);
    }

    /**
     * @param \eZ\Publish\API\Repository\Events\Content\DeleteVersionEvent $event or one of the others with a content
     */
    public function onContentChange($event): void
    {
        $contentInfo = $event instanceof DeleteVersionEvent ? $event->getVersionInfo()->getContentInfo() : $event->getContentInfo();
        $this->addContent($contentInfo->id);
    }

    /**
     * @param \eZ\Publish\API\Repository\Events\Content\HideContentEvent|\eZ\Publish\API\Repository\Events\Content\RevealContentEvent $event
     */
    public function onContentVisibility($event): void
    {
        $changes = new PlatformChanges();
        $changes->contentIdsWithSubtree[$event->getContentInfo()->id] = true;
        $this->collector->add($changes);
    }

    public function beforeDeleteContent(BeforeDeleteContentEvent $event): void
    {
        $this->collectContentRemoval($event->getContentInfo()->id);
    }

    public function beforeDeleteUser(BeforeDeleteUserEvent $event): void
    {
        $this->collectContentRemoval($event->getUser()->id);
    }

    public function beforeDeleteUserGroup(BeforeDeleteUserGroupEvent $event): void
    {
        $this->collectContentRemoval($event->getUserGroup()->id);
    }

    public function onDeleteContent(DeleteContentEvent $event): void
    {
        $this->addRemoval('content-' . $event->getContentInfo()->id);
    }

    public function onDeleteUser(DeleteUserEvent $event): void
    {
        $this->addRemoval('content-' . $event->getUser()->id, $event->getUser()->id);
    }

    public function onDeleteUserGroup(DeleteUserGroupEvent $event): void
    {
        $this->addRemoval('content-' . $event->getUserGroup()->id, null, true);
    }

    /**
     * @param \eZ\Publish\API\Repository\Events\Location\BeforeDeleteLocationEvent|\eZ\Publish\API\Repository\Events\Trash\BeforeTrashEvent $event
     */
    public function beforeRemoveLocation($event): void
    {
        $location = $event->getLocation();
        $changes = new PlatformChanges();
        $this->collectRemoval($changes, $location->id, $location->parentLocationId, $location->pathString);
        $this->removals['location-' . $location->id] = $changes;
    }

    /**
     * @param \eZ\Publish\API\Repository\Events\Location\DeleteLocationEvent|\eZ\Publish\API\Repository\Events\Trash\TrashEvent $event
     */
    public function onRemoveLocation($event): void
    {
        $this->addRemoval('location-' . $event->getLocation()->id);
    }

    public function onDeleteTrashItem(DeleteTrashItemEvent $event): void
    {
        $changes = new PlatformChanges();
        $changes->searchContentIds[$event->getTrashItem()->contentId] = true;
        $this->collector->add($changes);
    }

    /**
     * @param \eZ\Publish\API\Repository\Events\Location\CreateLocationEvent|\eZ\Publish\API\Repository\Events\Location\UpdateLocationEvent|\eZ\Publish\API\Repository\Events\Trash\RecoverEvent $event
     */
    public function onLocationChange($event): void
    {
        $location = $event->getLocation();
        $changes = new PlatformChanges();
        $changes->contentIds[$location->contentId] = true;
        $changes->searchContentIds[$location->contentId] = true;
        $changes->locationIds = [$location->id => true, $location->parentLocationId => true];
        if (!$event instanceof UpdateLocationEvent) {
            $contentIds = $event instanceof RecoverEvent ? $this->loadSubtreeContentIds($location->id) : [$location->contentId => true];
            $changes->contentIds += $contentIds;
            $changes->searchContentIds += $contentIds;
            $this->addPath($changes, $location->pathString, $contentIds);
        }
        $this->collector->add($changes);
    }

    /**
     * @param \eZ\Publish\API\Repository\Events\Location\HideLocationEvent|\eZ\Publish\API\Repository\Events\Location\UnhideLocationEvent|\eZ\Publish\API\Repository\Events\Section\AssignSectionToSubtreeEvent $event
     */
    public function onSubtreeChange($event): void
    {
        $changes = new PlatformChanges();
        $changes->subtreeLocationIds[$event->getLocation()->id] = true;
        $this->collector->add($changes);
    }

    public function onCopySubtree(CopySubtreeEvent $event): void
    {
        $location = $event->getLocation();
        $changes = new PlatformChanges();
        $changes->subtreeLocationIds[$location->id] = true;
        $changes->locationIds[$event->getTargetParentLocation()->id] = true;
        $changes->searchContentIds = $this->loadSubtreeContentIds($location->id);
        $this->addPath($changes, $location->pathString, $changes->searchContentIds);
        $this->collector->add($changes);
    }

    public function onMoveSubtree(MoveSubtreeEvent $event): void
    {
        $location = $event->getLocation();
        $changes = new PlatformChanges();
        $this->moveLocation($changes, $location);
        $changes->locationIds[$event->getNewParentLocation()->id] = true;
        if ($changes->paths !== []) {
            $changes->paths[$event->getNewParentLocation()->pathString] = true;
        }
        $this->collector->add($changes);
    }

    public function onSwapLocation(SwapLocationEvent $event): void
    {
        $changes = new PlatformChanges();
        $this->moveLocation($changes, $event->getLocation1());
        $this->moveLocation($changes, $event->getLocation2());
        $changes->searchContentIds = [$event->getLocation1()->contentId => true, $event->getLocation2()->contentId => true];
        $this->collector->add($changes);
    }

    /**
     * @param \eZ\Publish\API\Repository\Events\Section\UpdateSectionEvent|\eZ\Publish\API\Repository\Events\Section\DeleteSectionEvent $event
     */
    public function onUpdateSection($event): void
    {
        $changes = new PlatformChanges();
        $changes->sectionIds[$event->getSection()->id] = true;
        $this->collector->add($changes);
    }

    public function onCreateUrlAlias(CreateUrlAliasEvent $event): void
    {
        $changes = new PlatformChanges();
        $changes->contentIds[$event->getLocation()->contentId] = true;
        $this->collector->add($changes);
    }

    /**
     * @param \eZ\Publish\API\Repository\Events\URLAlias\CreateGlobalUrlAliasEvent|\eZ\Publish\API\Repository\Events\URLAlias\RemoveAliasesEvent $event
     */
    public function onUrlAliasesChange($event): void
    {
        $changes = new PlatformChanges();
        foreach ($event instanceof RemoveAliasesEvent ? $event->getAliasList() : [$event->getUrlAlias()] as $alias) {
            if ($alias->type === URLAlias::LOCATION) {
                $changes->locationIds[(int)$alias->destination] = true;
            }
        }
        $this->collector->add($changes);
    }

    public function onUrlWildcardChange(): void
    {
        $changes = new PlatformChanges();
        $changes->urlWildcards = true;
        $this->collector->add($changes);
    }

    public function onContentTypeChange(): void
    {
        $changes = new PlatformChanges();
        $changes->contentTypes = true;
        // as when Exponential stores a class
        $changes->allContent = true;
        $this->collector->add($changes);
    }

    public function onLanguageChange(): void
    {
        $changes = new PlatformChanges();
        $changes->languages = true;
        $this->collector->add($changes);
    }

    public function onObjectStateChange(): void
    {
        $changes = new PlatformChanges();
        $changes->objectStates = true;
        $this->collector->add($changes);
    }

    public function onDeleteObjectState(): void
    {
        $changes = new PlatformChanges();
        $changes->objectStates = true;
        // the content that had it has another state now
        $changes->allContent = true;
        $this->collector->add($changes);
    }

    /**
     * @param \eZ\Publish\API\Repository\Events\User\CreateUserEvent|\eZ\Publish\API\Repository\Events\User\UpdateUserEvent|\eZ\Publish\API\Repository\Events\User\UpdateUserPasswordEvent $event
     */
    public function onUserChange($event): void
    {
        $this->addContent($event->getUser()->id, true);
    }

    /**
     * @param \eZ\Publish\API\Repository\Events\User\CreateUserGroupEvent|\eZ\Publish\API\Repository\Events\User\UpdateUserGroupEvent $event
     */
    public function onUserGroupChange($event): void
    {
        $this->addContent($event->getUserGroup()->id);
    }

    /**
     * @param \eZ\Publish\API\Repository\Events\User\AssignUserToUserGroupEvent|\eZ\Publish\API\Repository\Events\User\UnAssignUserFromUserGroupEvent $event
     */
    public function onUserGroupMembership($event): void
    {
        $changes = new PlatformChanges();
        $changes->userIds[$event->getUser()->id] = true;
        $changes->contentIds[$event->getUser()->id] = true;
        $changes->searchContentIds[$event->getUser()->id] = true;
        // the group lists its members
        $changes->contentIds[$event->getUserGroup()->id] = true;
        $this->collector->add($changes);
    }

    public function onRightsChange(): void
    {
        $changes = new PlatformChanges();
        $changes->rights = true;
        $this->collector->add($changes);
    }

    private function addContent(int $contentId, bool $isUser = false): void
    {
        $changes = new PlatformChanges();
        $changes->contentIds[$contentId] = true;
        $changes->searchContentIds[$contentId] = true;
        if ($isUser) {
            $changes->userIds[$contentId] = true;
        }
        $this->collector->add($changes);
    }

    private function moveLocation(PlatformChanges $changes, Location $location): void
    {
        // the location as it was before
        $changes->subtreeLocationIds[$location->id] = true;
        $changes->movedLocationIds[$location->id] = true;
        $changes->locationIds[$location->parentLocationId] = true;
        $this->addPath($changes, $location->pathString, $this->loadSubtreeContentIds($location->id));
    }

    /**
     * @return array<int, true>
     */
    private function loadSubtreeContentIds(int $locationId): array
    {
        return array_fill_keys(array_map('intval', $this->persistenceHandler->locationHandler()->loadSubtreeIds($locationId)), true);
    }

    /**
     * A user who comes, goes or moves has other rights; a user group concerns everyone in it, so its path is noted.
     *
     * @param array<int, true> $contentIds everything at the path and below it
     */
    private function addPath(PlatformChanges $changes, string $path, array $contentIds): void
    {
        if (\count($contentIds) === 1) {
            $contentId = (int)key($contentIds);
            try {
                $this->persistenceHandler->userHandler()->load($contentId);
                $changes->userIds[$contentId] = true;

                return;
            } catch (NotFoundException $e) {
                // not a user
            }
        }

        $changes->paths[$path] = true;
    }

    /**
     * Only before the removal can be read what goes with it.
     */
    private function collectContentRemoval(int $contentId): void
    {
        $changes = new PlatformChanges();
        $changes->contentIds[$contentId] = true;
        $changes->searchContentIds[$contentId] = true;
        foreach ($this->persistenceHandler->locationHandler()->loadLocationsByContent($contentId) as $location) {
            $this->collectRemoval($changes, $location->id, $location->parentId, $location->pathString);
        }
        $this->collectRelatedContent($changes, [$contentId]);
        $this->removals['content-' . $contentId] = $changes;
    }

    private function collectRemoval(PlatformChanges $changes, int $locationId, int $parentLocationId, string $pathString): void
    {
        $contentIds = [];
        foreach ($this->persistenceHandler->locationHandler()->loadSubtreeIds($locationId) as $id => $contentId) {
            $contentIds[(int)$contentId] = true;
            $changes->locationIds[(int)$id] = true;
            $changes->removedLocationIds[(int)$id] = true;
        }
        $changes->contentIds += $contentIds;
        $changes->searchContentIds += $contentIds;
        $changes->locationIds[$parentLocationId] = true;
        $this->addPath($changes, $pathString, $contentIds);
        $this->collectRelatedContent($changes, array_keys($contentIds));
    }

    /**
     * The pages that show the removed content. Above the limit all pages are cleared anyway.
     *
     * @param int[] $contentIds
     */
    private function collectRelatedContent(PlatformChanges $changes, array $contentIds): void
    {
        if (\count($contentIds) > $this->limit) {
            return;
        }

        foreach ($contentIds as $contentId) {
            foreach ($this->persistenceHandler->contentHandler()->loadReverseRelations($contentId) as $relation) {
                $changes->contentIds[(int)$relation->sourceContentId] = true;
            }
        }
    }

    private function addRemoval(string $key, ?int $userId = null, bool $rights = false): void
    {
        $changes = $this->removals[$key] ?? new PlatformChanges();
        unset($this->removals[$key]);
        if ($userId !== null) {
            $changes->userIds[$userId] = true;
        }
        $changes->rights = $changes->rights || $rights;
        $this->collector->add($changes);
    }
}
