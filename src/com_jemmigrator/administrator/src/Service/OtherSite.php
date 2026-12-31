<?php
/**
 * @package    JEM Migrator
 * @copyright  (C) 2026 joomlaeventmanager.net
 * @license    https://www.gnu.org/licenses/gpl-3.0 GNU/GPL
 */

namespace JemProject\Component\JemMigrator\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseFactory;
use Joomla\Database\DatabaseInterface;

/**
 * Optional connection to the database of another Joomla site. The details are
 * kept in the session of the administrator only. Once a connection is chosen,
 * a failure never falls back to the tables of this site.
 */
final class OtherSite
{
    private const STATE = 'com_jemmigrator.othersite';

    private static ?DatabaseInterface $database = null;

    public static function isActive(): bool
    {
        return self::config() !== [];
    }

    /** @return array{host?: string, user?: string, password?: string, database?: string, prefix?: string, timezone?: string, id?: string} */
    public static function config(): array
    {
        return (array) Factory::getApplication()->getUserState(self::STATE, []);
    }

    /** Check the details and use them from now on. */
    public static function connect(array $config): void
    {
        $app = Factory::getApplication();

        // Without an account the database user of this site is used.
        if ($config['host'] === '' && $config['user'] === '' && $config['password'] === '') {
            $config['host'] = (string) $app->get('host');
            $config['user'] = (string) $app->get('user');
            $config['password'] = (string) $app->get('password');
        }

        if ($config['host'] === '' || $config['user'] === '' || $config['database'] === ''
            || !preg_match('/^[A-Za-z0-9_]{1,64}$/', $config['prefix'])
            || !\in_array($config['timezone'], \DateTimeZone::listIdentifiers(), true)) {
            throw new \RuntimeException(Text::_('COM_JEMMIGRATOR_OTHERSITE_ERROR_INPUT'));
        }

        $db = self::open($config);
        $tables = $db->getTableList();

        foreach (['extensions', 'categories', 'users', 'viewlevels'] as $table) {
            if (!\in_array($config['prefix'] . $table, $tables, true)) {
                throw new \RuntimeException(Text::sprintf('COM_JEMMIGRATOR_OTHERSITE_ERROR_TABLES', $config['prefix'] . $table));
            }
        }

        $local = Factory::getContainer()->get('DatabaseDriver');
        $place = "SELECT CONCAT(@@hostname, ':', @@port, '/', DATABASE())";

        if ($local->getPrefix() === $config['prefix']
            && $local->setQuery($place)->loadResult() === $db->setQuery($place)->loadResult()) {
            throw new \RuntimeException(Text::_('COM_JEMMIGRATOR_OTHERSITE_ERROR_SAME'));
        }

        // Identifies the site itself, so that another host name for the same
        // database does not import everything twice.
        $config['id'] = substr(hash('sha256', implode('|', [
            $config['database'], $config['prefix'],
            (string) $db->setQuery('SELECT registerDate FROM ' . $db->quoteName('#__users') . ' ORDER BY id', 0, 1)->loadResult(),
        ])), 0, 10);

        self::$database = $db;
        $app->setUserState(self::STATE, $config);
    }

    public static function disconnect(): void
    {
        self::$database = null;
        Factory::getApplication()->setUserState(self::STATE, null);
    }

    public static function database(): DatabaseInterface
    {
        return self::$database ??= self::open(self::config());
    }

    private static function open(array $config): DatabaseInterface
    {
        try {
            $db = (new DatabaseFactory())->getDriver('mysqli', [
                'host' => $config['host'],
                'user' => $config['user'],
                'password' => $config['password'],
                'database' => $config['database'],
                'prefix' => $config['prefix'],
            ]);
            $db->connect();
            // The server itself now refuses every write on this connection.
            $db->setQuery('SET SESSION TRANSACTION READ ONLY')->execute();
        } catch (\Throwable $e) {
            throw new \RuntimeException(Text::sprintf('COM_JEMMIGRATOR_OTHERSITE_ERROR_CONNECT', $e->getMessage()), 0, $e);
        }

        return $db;
    }
}
