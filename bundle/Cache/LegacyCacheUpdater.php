<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Cache;

use Closure;
use eZCache;
use eZContentCacheManager;
use eZContentClass;
use eZContentLanguage;
use eZContentObject;
use eZContentObjectTreeNode;
use eZContentOperationCollection;
use eZDB;
use eZExpiryHandler;
use eZINI;
use eZSearch;
use eZURLWildcard;
use eZUser;
use ezpEvent;
use EzSystems\PlatformHttpCacheBundle\Handler\ContentTagInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Brings the caches and the search index of Exponential up to date after changes made through the Platform's API,
 * with the functions Exponential's own admin uses.
 *
 * @internal
 */
class LegacyCacheUpdater
{
    /** For the log */
    public const HINT = 'It is tried once more at the end of the request, command or message. If this line comes twice, or the process ends before that, run: php bin/console exponential:legacy:script ' . self::CLEAR_CACHES;

    private const CLEAR_CACHES = 'bin/php/ezcache.php --clear-all';
    private const REBUILD_SEARCH_INDEX = 'bin/php/updatesearchindex.php';

    /** @var \Closure returns the legacy kernel */
    private $legacyKernel;

    /** @var \eZ\Bundle\EzPublishLegacyBundle\Cache\PersistenceCachePurger */
    private $persistenceCachePurger;

    /** @var \eZ\Bundle\EzPublishLegacyBundle\Cache\SwitchableHttpCachePurger */
    private $httpCachePurger;

    /** @var int */
    private $limit;

    /** @var \Psr\Log\LoggerInterface */
    private $logger;

    /** @var array<int, true> locations whose pages Exponential has cleared in this run */
    private $clearedLocationIds = [];

    /** @var bool */
    private $isAllCleared = false;

    /** @var \eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChanges */
    private $failedChanges;

    /** @var \eZ\Bundle\EzPublishLegacyBundle\Cache\LegacyDatabaseGuard */
    private $database;

    public function __construct(
        Closure $legacyKernel,
        PersistenceCachePurger $persistenceCachePurger,
        SwitchableHttpCachePurger $httpCachePurger,
        int $limit = 100,
        ?LoggerInterface $logger = null
    ) {
        $this->legacyKernel = $legacyKernel;
        $this->persistenceCachePurger = $persistenceCachePurger;
        $this->httpCachePurger = $httpCachePurger;
        $this->limit = $limit;
        $this->logger = $logger ?? new NullLogger();
        $this->failedChanges = new PlatformChanges();
    }

    /**
     * @return \eZ\Bundle\EzPublishLegacyBundle\Cache\PlatformChanges what could not be done
     */
    public function update(PlatformChanges $changes): PlatformChanges
    {
        $this->failedChanges = new PlatformChanges();
        $this->clearedLocationIds = [];
        $this->isAllCleared = false;

        // The Platform has cleared its own caches: Exponential's events must not clear them a second time
        $this->persistenceCachePurger->switchOff();
        $this->httpCachePurger->switchOff();
        try {
            $legacyKernel = ($this->legacyKernel)();
            $legacyKernel->runCallback(
                function () use ($changes): void {
                    $this->database = new LegacyDatabaseGuard(eZDB::instance());
                    $this->database->run(function () use ($changes): void {
                        $this->updateLegacy($changes);
                    });
                },
                false,
                false
            );
        } finally {
            $this->persistenceCachePurger->switchOn();
            $this->httpCachePurger->switchOn();
            // after Exponential's caches: a page fetched in between was built from them and holds the old content
            $this->purgeHttpCache();
        }

        return $this->failedChanges;
    }

    private function purgeHttpCache(): void
    {
        if ($this->isAllCleared) {
            $this->httpCachePurger->purgeAll();
        } elseif ($this->clearedLocationIds !== []) {
            $this->httpCachePurger->purge(array_map(
                static function (int $locationId): string {
                    return ContentTagInterface::LOCATION_PREFIX . $locationId;
                },
                array_keys($this->clearedLocationIds)
            ));
        }
    }

    /**
     * Within the legacy kernel. Rights come first, the search index last; an error in one step does not keep the
     * others from being done.
     */
    private function updateLegacy(PlatformChanges $changes): void
    {
        $events = ezpEvent::getInstance();
        $listener = $events->attach('content/cache', function ($locationIds): void {
            foreach ((array)$locationIds as $locationId) {
                $this->clearedLocationIds[(int)$locationId] = true;
            }
        });

        try {
            $this->forgetLoadedObjects($changes);

            $this->step('rights', $changes, ['rights', 'userIds', 'paths', 'allContent'], function () use ($changes): void {
                $this->updateRights($changes);
            });
            $this->step('content types', $changes, ['contentTypes'], static function () use ($changes): void {
                if ($changes->contentTypes) {
                    self::expire(['user-class-cache', 'class-identifier-cache', 'sort-key-cache']);
                }
            });
            $this->step('object states', $changes, ['objectStates'], static function () use ($changes): void {
                if ($changes->objectStates) {
                    eZCache::clearStateLimitations(null);
                }
            });
            $this->step('URL wildcards', $changes, ['urlWildcards'], static function () use ($changes): void {
                if ($changes->urlWildcards) {
                    eZURLWildcard::expireCache();
                }
            });
            $this->step('pages', $changes, ['contentIds', 'contentIdsWithSubtree', 'locationIds', 'subtreeLocationIds', 'sectionIds', 'allContent'], function () use ($changes): void {
                $this->updatePages($changes);
            });
            $this->step('search index', $changes, ['searchContentIds', 'removedLocationIds', 'movedLocationIds', 'subtreeLocationIds', 'contentIdsWithSubtree'], function () use ($changes): void {
                $this->updateSearchIndex($changes);
            });
        } finally {
            $events->detach('content/cache', $listener);
            // free the memory in long imports
            eZContentObject::clearCache();
        }
    }

    /**
     * @param string[] $properties what the step works off, kept if it fails
     */
    private function step(string $name, PlatformChanges $changes, array $properties, Closure $step): void
    {
        try {
            $this->database->retry(static function () use ($step): void {
                // what a failed attempt has read may be old
                eZContentObject::clearCache();
                $step();
            });
        } catch (Throwable $e) {
            $failedChanges = $changes->only($properties);
            $this->logger->error(
                sprintf(
                    'Exponential\'s %s could not be brought up to date after a change made through the Platform (%s): %s. %s',
                    $name,
                    $failedChanges->describe(),
                    $e->getMessage(),
                    $name === 'search index' ? str_replace(self::CLEAR_CACHES, self::REBUILD_SEARCH_INDEX, self::HINT) : self::HINT
                ),
                ['exception' => $e]
            );
            $this->failedChanges->merge($failedChanges);
        }
    }

    /**
     * What this process has read from the database before the change.
     */
    private function forgetLoadedObjects(PlatformChanges $changes): void
    {
        eZContentObject::clearCache();
        if (class_exists('expRequestObjectCache')) {
            \expRequestObjectCache::clear();
        }
        if ($changes->contentTypes && method_exists(eZContentClass::class, 'expireCache')) {
            eZContentClass::expireCache();
        }
        if ($changes->languages) {
            eZContentLanguage::expireCache();
        }
    }

    private function updateRights(PlatformChanges $changes): void
    {
        $rights = $changes->rights;
        $userRoot = '/' . (int)eZINI::instance('content.ini')->variable('NodeSettings', 'UserRootNode') . '/';
        foreach (array_keys($changes->paths) as $path) {
            // a user group has moved, has gone or is new or back
            $rights = $rights || strpos($path, $userRoot) !== false;
        }

        if ($rights) {
            // cached pages hold what the rights allowed when they were built
            $changes->allContent = true;
            eZUser::cleanupCache();
            self::expire(['user-class-cache']);
            // Rights are PHP files. A web process may use its compiled copy of the old file until OPcache looks at the
            // file again; until then no file counts, and the rights are read from the database.
            self::expire(['user-info-cache'], 1 + min(60, max(2, (int)ini_get('opcache.revalidate_freq'))));
        }

        if ($changes->userIds !== [] && method_exists(eZExpiryHandler::class, 'increment')) {
            // rights that another request is just reading are not kept; nobody's cache is cleared by this
            eZExpiryHandler::increment('user-info-cache-sequence');
        }
        foreach (array_keys($changes->userIds) as $userId) {
            eZUser::purgeUserCacheByUserId($userId);
        }
    }

    private function updatePages(PlatformChanges $changes): void
    {
        $contentIds = $changes->contentIds;
        $locationIds = $changes->locationIds;

        if (!$changes->allContent) {
            $subtrees = $changes->subtreeLocationIds;
            foreach (array_keys($changes->contentIdsWithSubtree) as $contentId) {
                $contentIds[$contentId] = true;
                $object = eZContentObject::fetch($contentId);
                foreach ($object instanceof eZContentObject ? $object->assignedNodes(false) : [] as $row) {
                    $subtrees[(int)$row['node_id']] = true;
                }
            }
            foreach (array_keys($changes->sectionIds) as $sectionId) {
                $rows = eZContentObject::fetchList(false, ['section_id' => $sectionId], 0, $this->limit + 1);
                foreach (\is_array($rows) ? $rows : [] as $row) {
                    $contentIds[(int)$row['id']] = true;
                }
            }
            foreach (array_keys($subtrees) as $locationId) {
                $contentIds += $this->loadSubtreeContentIds($locationId);
            }
        }

        if ($changes->allContent || max(\count($contentIds), \count($locationIds)) > $this->limit) {
            eZContentCacheManager::clearAllContentCache(true);
            self::expire(['content-view-cache', 'template-block-cache', 'content-tree-menu']);
            $this->isAllCleared = true;

            return;
        }

        foreach (array_keys($contentIds) as $contentId) {
            eZContentCacheManager::clearContentCacheIfNeeded($contentId);
        }
        if ($locationIds !== []) {
            eZContentCacheManager::clearNodeViewCacheArray(array_keys($locationIds), array_keys($contentIds));
        }
    }

    /**
     * @return array<int, true> one more than the limit at most
     */
    private function loadSubtreeContentIds(int $locationId): array
    {
        $node = eZContentObjectTreeNode::fetch($locationId);
        if (!$node instanceof eZContentObjectTreeNode) {
            return [];
        }

        $contentIds = [(int)$node->attribute('contentobject_id') => true];
        $rows = $node->subTree([
            'AsObject' => false,
            'Limitation' => [], // everything, not only what the current user may read
            'IgnoreVisibility' => true,
            'Limit' => $this->limit + 1,
        ]);
        foreach (\is_array($rows) ? $rows : [] as $row) {
            $contentIds[(int)($row['contentobject_id'] ?? $row['id'])] = true;
        }

        return $contentIds;
    }

    private function updateSearchIndex(PlatformChanges $changes): void
    {
        $ini = eZINI::instance();
        $delayedIndexing = $ini->variable('SearchSettings', 'DelayedIndexing');
        if (\count($changes->searchContentIds) > $this->limit) {
            $ini->setVariable('SearchSettings', 'DelayedIndexing', 'enabled');
        }

        try {
            foreach (array_keys($changes->searchContentIds) as $contentId) {
                $object = eZContentObject::fetch($contentId);
                if ($object instanceof eZContentObject && (int)$object->attribute('status') === eZContentObject::STATUS_PUBLISHED) {
                    eZContentOperationCollection::registerSearchObject($contentId);
                } else {
                    eZSearch::removeObjectById($contentId);
                }
                eZContentObject::clearCache([$contentId]);
            }
        } finally {
            $ini->setVariable('SearchSettings', 'DelayedIndexing', $delayedIndexing);
        }

        if ($changes->removedLocationIds !== []) {
            eZSearch::removeNodes(array_keys($changes->removedLocationIds));
        }

        $locationIds = $changes->subtreeLocationIds;
        foreach (array_keys($changes->contentIdsWithSubtree) as $contentId) {
            $object = eZContentObject::fetch($contentId);
            foreach ($object instanceof eZContentObject ? $object->assignedNodes(false) : [] as $row) {
                $locationIds[(int)$row['node_id']] = true;
            }
        }
        foreach (array_keys($locationIds) as $locationId) {
            $node = eZContentObjectTreeNode::fetch($locationId);
            if (!$node instanceof eZContentObjectTreeNode) {
                continue;
            }
            $contentId = (int)$node->attribute('contentobject_id');
            if (isset($changes->movedLocationIds[$locationId])) {
                $object = $node->object();
                eZSearch::addNodeAssignment((int)$object->attribute('main_node_id'), $contentId, [$locationId], true);
            }
            eZSearch::updateNodeSection($locationId, (int)$node->object()->attribute('section_id'));
            eZSearch::updateNodeVisibility($locationId, $node->attribute('is_invisible') ? 'hide' : 'show');
        }
    }

    /**
     * Exponential compares the time of a cache file with the time of the expiry in whole seconds: a file written in
     * the second of the change would still count as current. Versions that do not notice when a cache was cleared
     * while its file was being built get some seconds more.
     *
     * @param string[] $names
     */
    private static function expire(array $names, int $seconds = 0): void
    {
        $handler = eZExpiryHandler::instance();
        $time = time() + (method_exists($handler, 'changedSince') ? 1 : 5) + $seconds;
        foreach ($names as $name) {
            $handler->setTimestamp($name, $time);
        }
        $handler->store();
    }
}
