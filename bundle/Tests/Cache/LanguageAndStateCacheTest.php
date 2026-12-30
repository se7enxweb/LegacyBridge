<?php

/**
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace eZ\Bundle\EzPublishLegacyBundle\Tests\Cache;

use Doctrine\DBAL\Connection;
use eZ\Bundle\EzPublishLegacyBundle\Cache\PersistenceCachePurger;
use eZ\Bundle\EzPublishLegacyBundle\LegacyMapper\Configuration;
use eZ\Publish\Core\MVC\Legacy\Event\PreBuildKernelEvent;
use ezpEvent;
use Ibexa\Contracts\Core\Persistence\Content\Language;
use Ibexa\Contracts\Core\Persistence\Content\Language\Handler as LanguageHandler;
use Ibexa\Contracts\Core\Persistence\Content\Location\Handler as LocationHandler;
use Ibexa\Contracts\Core\Persistence\Content\ObjectState;
use Ibexa\Contracts\Core\Persistence\Content\ObjectState\Group;
use Ibexa\Contracts\Core\Persistence\Content\ObjectState\Handler as ObjectStateHandler;
use Ibexa\Contracts\Core\Persistence\Handler as PersistenceHandler;
use Ibexa\Contracts\Core\SiteAccess\ConfigResolverInterface;
use Ibexa\Contracts\HttpCache\PurgeClient\PurgeClientInterface;
use Ibexa\Core\Base\Exceptions\NotFoundException;
use Ibexa\Core\FieldType\Image\AliasCleanerInterface;
use Ibexa\Core\MVC\Symfony\Routing\Generator\UrlAliasGenerator;
use Ibexa\Core\Persistence\Cache\Adapter\TransactionalInMemoryCacheAdapter;
use Ibexa\Core\Persistence\Cache\ContentLanguageHandler as CachedLanguageHandler;
use Ibexa\Core\Persistence\Cache\Identifier\CacheIdentifierGenerator;
use Ibexa\Core\Persistence\Cache\Identifier\CacheIdentifierSanitizer;
use Ibexa\Core\Persistence\Cache\InMemory\InMemoryCache;
use Ibexa\Core\Persistence\Cache\LocationPathConverter;
use Ibexa\Core\Persistence\Cache\ObjectStateHandler as CachedObjectStateHandler;
use Ibexa\Core\Persistence\Cache\PersistenceLogger;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag as ContainerParameterBag;
use Symfony\Component\HttpFoundation\ParameterBag;
use Symfony\Component\Yaml\Yaml;

/**
 * Exponential adds languages and object states, and the lists in the cache of the Platform follow. The cache and the
 * handlers in front of the database are the real ones of the Platform.
 */
final class LanguageAndStateCacheTest extends TestCase
{
    /** @var array<int, Language> what is in the database */
    private $languages = [];

    /** @var array<int, ObjectState> */
    private $states = [];

    /** @var array<int, Group> */
    private $groups = [];

    /** @var CachedLanguageHandler */
    private $languageHandler;

    /** @var CachedObjectStateHandler */
    private $stateHandler;

    /** @var PersistenceCachePurger */
    private $purger;

    protected function setUp(): void
    {
        $this->languages = [2 => $this->language(2, 'eng-GB')];
        $this->groups = [2 => new Group(['id' => 2, 'identifier' => 'ez_lock'])];
        $this->states = [1 => $this->state(1, 'not_locked')];

        $patterns = Yaml::parseFile(
            dirname((string)(new ReflectionClass(CachedLanguageHandler::class))->getFileName(), 3)
            . '/Resources/settings/storage_engines/cache.yml',
            Yaml::PARSE_CUSTOM_TAGS
        )['parameters'];
        // A percent sign is doubled in the parameters of a container
        $generator = new CacheIdentifierGenerator(
            'ibx-',
            str_replace('%%', '%', $patterns['ibexa.core.persistence.cache.tag_patterns']),
            str_replace('%%', '%', $patterns['ibexa.core.persistence.cache.key_patterns'])
        );
        $inMemory = new InMemoryCache(60000);
        $cache = new TransactionalInMemoryCacheAdapter(new TagAwareAdapter(new ArrayAdapter()), [$inMemory]);
        $arguments = [
            $cache,
            new PersistenceLogger(),
            $inMemory,
            $this->database(),
            $generator,
            new CacheIdentifierSanitizer(),
            new LocationPathConverter(),
        ];
        $this->languageHandler = new CachedLanguageHandler(...$arguments);
        $this->stateHandler = new CachedObjectStateHandler(...$arguments);
        $this->purger = new PersistenceCachePurger(
            $cache,
            $this->createMock(LocationHandler::class),
            $generator,
            true,
            true,
            $this->stateHandler
        );
    }

    public function testNewLanguageIsInTheList(): void
    {
        self::assertSame(['eng-GB'], $this->languageCodes());
        $this->languages[4] = $this->language(4, 'ger-DE');
        self::assertSame(['eng-GB'], $this->languageCodes(), 'The list is in the cache.');

        $this->purger->languages(4);

        self::assertSame(['eng-GB', 'ger-DE'], $this->languageCodes());
    }

    public function testRemovedLanguagesAreNotInTheList(): void
    {
        $this->languages[4] = $this->language(4, 'ger-DE');
        self::assertSame(['eng-GB', 'ger-DE'], $this->languageCodes());
        unset($this->languages[4]);

        $this->purger->languages(['4']);

        self::assertSame(['eng-GB'], $this->languageCodes());
    }

    public function testNewStateIsInTheListOfItsGroup(): void
    {
        self::assertSame(['not_locked'], $this->stateIdentifiers());
        $this->states[2] = $this->state(2, 'locked');
        self::assertSame(['not_locked'], $this->stateIdentifiers(), 'The list is in the cache.');

        $this->purger->state(2);

        self::assertSame(['not_locked', 'locked'], $this->stateIdentifiers());
    }

    public function testChangedState(): void
    {
        self::assertSame(['not_locked'], $this->stateIdentifiers());
        self::assertSame('not_locked', $this->stateHandler->load(1)->identifier);
        $this->states[1] = $this->state(1, 'open');

        $this->purger->state('1');

        self::assertSame('open', $this->stateHandler->load(1)->identifier);
        self::assertSame(['open'], $this->stateIdentifiers());
    }

    public function testRemovedState(): void
    {
        self::assertSame(['not_locked'], $this->stateIdentifiers());
        $this->states = [];

        $this->purger->state(1);

        self::assertSame([], $this->stateIdentifiers());
    }

    public function testStateGroups(): void
    {
        self::assertSame(['ez_lock'], $this->groupIdentifiers());
        $this->groups[3] = new Group(['id' => 3, 'identifier' => 'review']);
        self::assertSame(['ez_lock'], $this->groupIdentifiers(), 'The list is in the cache.');

        $this->purger->stateGroup(3);
        self::assertSame(['ez_lock', 'review'], $this->groupIdentifiers());

        $this->groups[3] = new Group(['id' => 3, 'identifier' => 'approval']);
        $this->purger->stateGroup(3);
        self::assertSame(['ez_lock', 'approval'], $this->groupIdentifiers());

        unset($this->groups[3]);
        $this->purger->stateGroup('3');
        self::assertSame(['ez_lock'], $this->groupIdentifiers());
    }

    public function testNothingIsClearedWhileSwitchedOff(): void
    {
        $this->languageCodes();
        $this->stateIdentifiers();
        $this->groupIdentifiers();
        $this->languages[4] = $this->language(4, 'ger-DE');
        $this->states[2] = $this->state(2, 'locked');
        $this->groups[3] = new Group(['id' => 3, 'identifier' => 'review']);
        $this->purger->switchOff();

        $this->purger->languages(4);
        $this->purger->state(2);
        $this->purger->stateGroup(3);

        self::assertSame(['eng-GB'], $this->languageCodes());
        self::assertSame(['not_locked'], $this->stateIdentifiers());
        self::assertSame(['ez_lock'], $this->groupIdentifiers());
    }

    /**
     * The names of the events are the ones Exponential sends.
     */
    public function testEventsOfExponentialClearTheCache(): void
    {
        $this->loadEventClass();
        $instance = new ReflectionProperty(ezpEvent::class, 'instance');
        $before = $instance->getValue();
        $instance->setValue(null, new ezpEvent(false));

        try {
            $this->configuration()->onBuildKernel(new PreBuildKernelEvent(new ParameterBag()));
            $this->languageCodes();
            $this->stateIdentifiers();
            $this->groupIdentifiers();
            $this->languages[4] = $this->language(4, 'ger-DE');
            $this->states[2] = $this->state(2, 'locked');
            $this->groups[3] = new Group(['id' => 3, 'identifier' => 'review']);

            ezpEvent::getInstance()->notify('content/translations/cache', [4]);
            ezpEvent::getInstance()->notify('content/state/cache', [2]);
            ezpEvent::getInstance()->notify('content/state/group/cache', [3]);
        } finally {
            $instance->setValue(null, $before);
        }

        self::assertSame(['eng-GB', 'ger-DE'], $this->languageCodes());
        self::assertSame(['not_locked', 'locked'], $this->stateIdentifiers());
        self::assertSame(['ez_lock', 'review'], $this->groupIdentifiers());
    }

    private function loadEventClass(): void
    {
        $file = dirname(__DIR__, 3) . '/vendor/se7enxweb/exponential/kernel/private/classes/ezpevent.php';
        if (!class_exists(ezpEvent::class) && is_file($file)) {
            require_once $file;
        }
        if (!class_exists(ezpEvent::class)) {
            self::markTestSkipped('Exponential is not installed.');
        }
    }

    private function configuration(): Configuration
    {
        $configResolver = $this->createMock(ConfigResolverInterface::class);
        $configResolver->method('getParameter')->willReturnCallback(
            static fn (string $name) => $name === 'image_variations' ? [] : null
        );
        $connection = $this->createMock(Connection::class);
        $connection->method('getParams')->willReturn([]);
        $configuration = new Configuration(
            $configResolver,
            $this->createMock(PurgeClientInterface::class),
            $this->purger,
            $this->createMock(UrlAliasGenerator::class),
            $connection,
            $this->createMock(AliasCleanerInterface::class),
            [
                'imagemagick_enabled' => false,
                'imagemagick_executable_path' => '',
                'imagemagick_executable' => '',
                'imagemagick_filters' => [],
            ]
        );
        $configuration->setParameterBag(new ContainerParameterBag());

        return $configuration;
    }

    private function database(): PersistenceHandler
    {
        $languages = $this->createMock(LanguageHandler::class);
        $languages->method('loadAll')->willReturnCallback(fn (): array => $this->languages);
        $states = $this->createMock(ObjectStateHandler::class);
        $states->method('loadAllGroups')->willReturnCallback(fn (): array => array_values($this->groups));
        $states->method('loadObjectStates')->willReturnCallback(fn (): array => array_values($this->states));
        $states->method('load')->willReturnCallback(function (int $id): ObjectState {
            if (!isset($this->states[$id])) {
                throw new NotFoundException('ObjectState', $id);
            }

            return $this->states[$id];
        });
        $database = $this->createMock(PersistenceHandler::class);
        $database->method('contentLanguageHandler')->willReturn($languages);
        $database->method('objectStateHandler')->willReturn($states);

        return $database;
    }

    private function language(int $id, string $code): Language
    {
        return new Language(['id' => $id, 'languageCode' => $code, 'name' => $code, 'isEnabled' => true]);
    }

    private function state(int $id, string $identifier): ObjectState
    {
        return new ObjectState(['id' => $id, 'groupId' => 2, 'identifier' => $identifier, 'priority' => $id]);
    }

    private function languageCodes(): array
    {
        $codes = [];
        foreach ($this->languageHandler->loadAll() as $language) {
            $codes[] = $language->languageCode;
        }

        return $codes;
    }

    private function stateIdentifiers(): array
    {
        return array_map(static fn (ObjectState $state): string => $state->identifier, $this->stateHandler->loadObjectStates(2));
    }

    private function groupIdentifiers(): array
    {
        return array_map(static fn (Group $group): string => $group->identifier, $this->stateHandler->loadAllGroups());
    }
}
