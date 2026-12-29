<?php

/**
 * @copyright Copyright (C) 7x. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
namespace eZ\Bundle\EzPublishLegacyBundle\Cache;

/**
 * What was changed through the Platform's API since Exponential's caches were last brought up to date.
 *
 * Only ids are kept, each once: what has to be done is decided from the state of the database when the list is
 * worked off, not from the order of the events.
 *
 * @internal
 */
final class PlatformChanges
{
    /** @var array<int, true> content whose pages are cleared */
    public $contentIds = [];

    /** @var array<int, true> content the search engine has to read again, or to forget when it is gone */
    public $searchContentIds = [];

    /** @var array<int, true> content whose locations are cleared with everything below them */
    public $contentIdsWithSubtree = [];

    /** @var array<int, true> locations that may be gone already */
    public $locationIds = [];

    /** @var array<int, true> locations that are cleared with everything below them */
    public $subtreeLocationIds = [];

    /** @var array<int, true> locations that are gone and have to leave the search index */
    public $removedLocationIds = [];

    /** @var array<int, true> locations that have moved with everything below them */
    public $movedLocationIds = [];

    /** @var array<int, true> sections whose content is cleared */
    public $sectionIds = [];

    /** @var array<int, true> users whose own data has changed */
    public $userIds = [];

    /** @var array<string, true> path strings of what was moved, added or removed, except single users */
    public $paths = [];

    /** @var bool all cached pages are cleared */
    public $allContent = false;

    /** @var bool the rights of all users are read again */
    public $rights = false;

    /** @var bool */
    public $contentTypes = false;

    /** @var bool */
    public $objectStates = false;

    /** @var bool */
    public $languages = false;

    /** @var bool */
    public $urlWildcards = false;

    public function isEmpty(): bool
    {
        return $this == new self();
    }

    /**
     * @param string[] $names
     *
     * @return self a new list with only these properties
     */
    public function only(array $names): self
    {
        $changes = new self();
        foreach ($names as $name) {
            $changes->$name = $this->$name;
        }

        return $changes;
    }

    /**
     * For the log: what is concerned, with the ids of the first ones.
     */
    public function describe(): string
    {
        $lists = [
            'content' => $this->contentIds + $this->searchContentIds + $this->contentIdsWithSubtree,
            'location' => $this->locationIds + $this->subtreeLocationIds + $this->removedLocationIds + $this->movedLocationIds,
            'section' => $this->sectionIds,
            'user' => $this->userIds,
        ];
        $parts = [];
        foreach ($lists as $name => $ids) {
            if ($ids !== []) {
                $more = \count($ids) - 20;
                $parts[] = $name . ' ' . implode(', ', array_keys(\array_slice($ids, 0, 20, true))) . ($more > 0 ? " and $more more" : '');
            }
        }

        return $parts === [] ? 'all content' : implode('; ', $parts);
    }

    public function merge(self $changes): void
    {
        foreach (get_object_vars($changes) as $name => $value) {
            $this->$name = \is_array($value) ? $this->$name + $value : $this->$name || $value;
        }
    }
}
