<?php

/**
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace eZ\Bundle\EzPublishLegacyBundle\LegacyMapper;

use RuntimeException;
use SensitiveParameter;

/**
 * Writes the address of a MongoDB database as the settings of Exponential, which builds its own address from them.
 */
final class MongoDbSettings
{
    /** The connection parameter in which the Platform keeps the address, see MongoDbDriver of the doctrine-schema */
    public const string URL_PARAMETER = 'mongodb_url';

    /** Written as part of URIOptions. Empty here, so that nothing from a site.ini changes what the address says */
    private const array SINGLE_OPTIONS = ['TLS', 'TLSCAFile', 'ReplicaSet', 'AuthSource', 'ReadPreference', 'RetryWrites'];

    /**
     * No message repeats the address: it can hold a password.
     *
     * @return array<string, string|string[]>
     */
    public static function fromUrl(#[SensitiveParameter] string $url): array
    {
        if (preg_match('#^mongodb\+srv://#i', $url) === 1) {
            throw new RuntimeException(
                'Exponential cannot use an address that begins with mongodb+srv://. ' .
                'Name the servers in the address of the database: mongodb://server1:27017,server2:27017/database'
            );
        }
        if (preg_match('#^mongodb://(?:([^@/?]*)@)?([^@/?]+)/([^/?]+)(?:\?(.*))?$#i', $url, $matches) !== 1) {
            throw new RuntimeException(
                'The address of the MongoDB database is not valid. Write it as mongodb://server:27017/database'
            );
        }
        [, $credentials, $servers, $database] = $matches;
        if (stripos($servers, '%2F') !== false) {
            throw new RuntimeException('Exponential cannot reach a MongoDB database by a socket. Name the server and the port');
        }

        // Exponential puts "server:port" together. With several servers, all but the last port are part of the first
        preg_match('#^(.*?)(?::(\d+))?$#', $servers, $server);
        [$user, $password] = explode(':', $credentials, 2) + [1 => ''];

        $settings = [
            'site.ini/DatabaseSettings/DatabaseImplementation' => 'mongodb',
            'site.ini/DatabaseSettings/Server' => $server[1],
            'site.ini/DatabaseSettings/Port' => $server[2] ?? '27017',
            'site.ini/DatabaseSettings/User' => rawurldecode($user),
            'site.ini/DatabaseSettings/Password' => rawurldecode($password),
            'site.ini/DatabaseSettings/Database' => rawurldecode($database),
            'site.ini/MongoWireSettings/URIOptions' => self::getOptions($matches[4] ?? ''),
        ];
        foreach (self::SINGLE_OPTIONS as $name) {
            $settings["site.ini/MongoWireSettings/$name"] = '';
        }

        return $settings;
    }

    /**
     * @return string[] name=value
     */
    private static function getOptions(string $query): array
    {
        $options = [];
        foreach (array_filter(explode('&', $query), static fn (string $option): bool => $option !== '') as $option) {
            [$name, $value] = explode('=', $option, 2) + [1 => ''];
            if (isset($options[strtolower($name)])) {
                throw new RuntimeException("Exponential takes the option \"$name\" in the address of the MongoDB database only once");
            }
            $options[strtolower($name)] = $name . '=' . rawurldecode($value);
        }

        return array_values($options);
    }
}
