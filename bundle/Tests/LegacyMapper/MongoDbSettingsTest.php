<?php

/**
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace eZ\Bundle\EzPublishLegacyBundle\Tests\LegacyMapper;

use eZ\Bundle\EzPublishLegacyBundle\LegacyMapper\MongoDbSettings;
use expMongoDB;
use expMongoWireProfile;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MongoDbSettingsTest extends TestCase
{
    /**
     * @dataProvider provideAddresses
     */
    public function testExponentialBuildsTheSameAddress(string $url, string $expected): void
    {
        $classes = dirname(__DIR__, 3) . '/vendor/se7enxweb/exponential/lib/ezdb/classes/';
        require_once $classes . 'ezdbinterface.php';
        require_once $classes . 'expmongowireprofile.php';
        require_once $classes . 'expmongodb.php';

        $settings = MongoDbSettings::fromUrl($url);
        $database = $wire = [];
        foreach ($settings as $name => $value) {
            [, $block, $variable] = explode('/', $name);
            if ($block === 'DatabaseSettings') {
                $database[$variable] = $value;
            } else {
                $wire[$variable] = $value;
            }
        }

        self::assertSame('mongodb', $database['DatabaseImplementation']);
        self::assertSame($expected, expMongoDB::connectionUri(
            $database['Server'],
            $database['Port'],
            $database['User'],
            $database['Password'],
            $database['Database'],
            expMongoWireProfile::uriOptions(expMongoWireProfile::get('mongodb'), $wire, $database['User'] !== '')
        ));
    }

    public static function provideAddresses(): iterable
    {
        yield 'one server' => ['mongodb://db1:27018/site', 'mongodb://db1:27018/site'];
        yield 'without a port' => ['mongodb://db1/site', 'mongodb://db1:27017/site'];
        yield 'IPv6' => ['mongodb://[::1]/site', 'mongodb://[::1]:27017/site'];
        yield 'replica set' => [
            'mongodb://db1:27018,db2,db3:27019/site?replicaSet=rs0',
            'mongodb://db1:27018,db2,db3:27019/site?replicaSet=rs0',
        ];
        yield 'user' => [
            'mongodb://us%40er:p%3Aa%2Fss@db1:27017/site?authSource=admin&tls=true&tlsCAFile=%2Fetc%2Fca.pem',
            'mongodb://us%40er:p%3Aa%2Fss@db1:27017/site?authSource=admin&tls=true&tlsCAFile=%2Fetc%2Fca.pem',
        ];
        yield 'user without a password' => ['mongodb://user@db1:27017/site', 'mongodb://user@db1:27017/site'];
        yield 'switched off' => [
            'mongodb://db1:27017/site?retryWrites=false&tls=false',
            'mongodb://db1:27017/site?retryWrites=false&tls=false',
        ];
    }

    public function testSettingsOfTheInstallationDoNotChangeTheAddress(): void
    {
        $settings = MongoDbSettings::fromUrl('mongodb://db1/site');

        self::assertSame('', $settings['site.ini/DatabaseSettings/User']);
        self::assertSame('', $settings['site.ini/DatabaseSettings/Password']);
        self::assertSame([], $settings['site.ini/MongoWireSettings/URIOptions']);
        foreach (['TLS', 'TLSCAFile', 'ReplicaSet', 'AuthSource', 'ReadPreference', 'RetryWrites'] as $name) {
            self::assertSame('', $settings['site.ini/MongoWireSettings/' . $name]);
        }
    }

    /**
     * @dataProvider provideAddressesExponentialCannotUse
     */
    public function testAddressExponentialCannotUse(string $url, string $message): void
    {
        try {
            MongoDbSettings::fromUrl($url);
            self::fail('No exception');
        } catch (RuntimeException $e) {
            self::assertStringContainsString($message, $e->getMessage());
            self::assertStringNotContainsString('secret', $e->getMessage());
        }
    }

    public static function provideAddressesExponentialCannotUse(): iterable
    {
        yield 'names of the servers from DNS' => ['mongodb+srv://user:secret@cluster.example.com/site', 'mongodb+srv://'];
        yield 'socket' => ['mongodb://user:secret@%2Ftmp%2Fmongodb-27017.sock/site', 'socket'];
        yield 'no database' => ['mongodb://user:secret@db1:27017', 'not valid'];
        yield 'option given twice' => [
            'mongodb://user:secret@db1/site?readPreferenceTags=dc:a&readPreferenceTags=dc:b',
            '"readPreferenceTags"',
        ];
    }
}
