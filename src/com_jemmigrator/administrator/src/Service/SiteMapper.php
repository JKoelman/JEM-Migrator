<?php
/**
 * @package    JEM Migrator
 * @copyright  (C) 2026 joomlaeventmanager.net
 * @license    https://www.gnu.org/licenses/gpl-3.0 GNU/GPL
 */

namespace JemProject\Component\JemMigrator\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

/**
 * Users and viewing access levels have other IDs on another site. Translate
 * them by e-mail address and by title before anything is planned.
 */
final class SiteMapper
{
    /** @var array<int, string> */
    private array $sourceLevels = [];

    /** @var array<string, int> */
    private array $localLevels = [];

    /** @var array<int, int> */
    private array $users = [];

    /** @var array<int, string> */
    private array $missing = [];

    public function __construct(DatabaseInterface $source, DatabaseInterface $local)
    {
        foreach ($this->rows($source, 'SELECT id, title AS name FROM #__viewlevels') as $row) {
            $this->sourceLevels[(int) $row->id] = (string) $row->name;
        }

        foreach ($this->rows($local, 'SELECT id, title AS name FROM #__viewlevels ORDER BY id DESC') as $row) {
            $this->localLevels[self::normalise((string) $row->name)] = (int) $row->id;
        }

        $local = array_column(array_map(
            static fn ($row): array => [self::normalise((string) $row->name), (int) $row->id],
            $this->rows($local, "SELECT id, email AS name FROM #__users WHERE email <> ''")
        ), 1, 0);

        foreach ($this->rows($source, "SELECT id, email AS name FROM #__users WHERE email <> ''") as $row) {
            $this->users[(int) $row->id] = $local[self::normalise((string) $row->name)] ?? 0;
        }
    }

    /**
     * @param  array  $payload  Events and categories in the JEM import format
     */
    public function apply(array $payload): array
    {
        foreach ($payload['categories'] as &$category) {
            $category['access'] = $this->level((int) $category['access']);
        }

        unset($category);

        foreach ($payload['events'] as &$event) {
            $event['access'] = $this->level((int) $event['access']);
            $event['created_by'] = $this->users[(int) $event['created_by']] ?? 0;

            if ($event['venue'] !== null) {
                $event['venue']['access'] = $this->level((int) $event['venue']['access']);
            }
        }

        unset($event);

        // Never guess: a wrong level could show private events to everyone.
        if ($this->missing) {
            throw new \RuntimeException(Text::sprintf('COM_JEMMIGRATOR_OTHERSITE_ERROR_LEVELS', implode(', ', $this->missing)));
        }

        return $payload;
    }

    private function level(int $id): int
    {
        $title = $this->sourceLevels[$id] ?? '#' . $id;
        $local = $this->localLevels[self::normalise($title)] ?? 0;

        if (!$local) {
            $this->missing[$id] = $title;
        }

        return $local;
    }

    private function rows(DatabaseInterface $db, string $sql): array
    {
        return $db->setQuery($sql)->loadObjectList() ?: [];
    }

    private static function normalise(string $value): string
    {
        return mb_strtolower(trim($value));
    }
}
