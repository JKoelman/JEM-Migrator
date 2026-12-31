<?php
/**
 * @package    JEM Migrator
 * @copyright  (C) 2026 joomlaeventmanager.net
 * @license    https://www.gnu.org/licenses/gpl-3.0 GNU/GPL
 */

namespace JemProject\Component\JemMigrator\Administrator\Adapter;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\Database\DatabaseInterface;

/**
 * Base class for source adapters. An adapter only reads the tables of its
 * source component and returns normalised categories and occurrences; JEM
 * Migrator converts them to the JEM import format and the JEM import plugin
 * validates and saves them.
 *
 * Normalised category:   src_id, src_parent, level, catname, alias,
 *                        description, access, published, color, language, image
 * Normalised occurrence: src_key (unique), src_series ('' = single event),
 *                        title, description, url, dates, times, enddates,
 *                        endtimes (site timezone), published, access,
 *                        created (UTC or null), created_by, categories
 *                        (source ids), venue (array or null), notes, status
 *                        ('ok' or 'skip'), image_intro, image_full
 * Venue:                 venue, street, postalCode, city, state, country,
 *                        latitude, longitude, url, image
 *
 * Based on the component migration example by JKoelman (JEM issue #2371).
 */
abstract class AbstractAdapter
{
    /** Common names that a site may use whatever its languages are. */
    private const LOCAL_COUNTRY_NAMES = [
        'usa' => 'US', 'uk' => 'GB', 'england' => 'GB', 'scotland' => 'GB', 'wales' => 'GB',
        'nederland' => 'NL', 'holland' => 'NL', 'the netherlands' => 'NL', 'belgië' => 'BE', 'belgique' => 'BE',
        'deutschland' => 'DE', 'österreich' => 'AT', 'schweiz' => 'CH', 'suisse' => 'CH', 'svizzera' => 'CH',
        'españa' => 'ES', 'italia' => 'IT', 'danmark' => 'DK', 'sverige' => 'SE', 'norge' => 'NO',
        'suomi' => 'FI', 'polska' => 'PL', 'česko' => 'CZ', 'magyarország' => 'HU', 'brasil' => 'BR',
    ];

    /** Database of the source site. */
    protected ReadOnlyDatabase $db;

    /** Database of this site, for lookups in JEM. */
    private ReadOnlyDatabase $localDb;

    private ?DatabaseInterface $otherDatabase = null;

    private string $otherTimezone = '';

    private string $otherId = '';

    /** @var array<string, string>|null */
    private ?array $countryNames = null;

    protected array $options = [
        'calendars' => [],
    ];

    public function __construct(DatabaseInterface $db)
    {
        $this->db = new ReadOnlyDatabase($db);
        $this->localDb = $this->db;
    }

    /** Read another Joomla site. Its records are kept apart from this site's. */
    final public function useOtherSite(DatabaseInterface $db, string $timezone, string $id): void
    {
        $this->db = new ReadOnlyDatabase($db);
        $this->otherDatabase = $db;
        $this->otherTimezone = $timezone;
        $this->otherId = $id;
    }

    final public function getOtherDatabase(): ?DatabaseInterface
    {
        return $this->otherDatabase;
    }

    /** Source name in the JEM import records, unique for each source site. */
    final public function getImportSource(): string
    {
        return $this->getSource() . ($this->otherId !== '' ? '_' . $this->otherId : '');
    }

    /** A parameter of the source component. */
    protected function getComponentParam(string $name, string $default = ''): string
    {
        $db = $this->db;
        $params = json_decode((string) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('element') . ' = ' . $db->quote($this->getElement()))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
        )->loadResult(), true);
        $value = \is_array($params) ? ($params[$name] ?? $default) : $default;

        return \is_scalar($value) ? (string) $value : $default;
    }

    /** Joomla timezone of the source site. */
    protected function getSourceSiteTimezone(): \DateTimeZone
    {
        return $this->otherTimezone !== '' ? new \DateTimeZone($this->otherTimezone) : $this->getSiteTimezone();
    }

    public function setOptions(array $options): void
    {
        $this->options = array_merge($this->options, $options);
    }

    /** Source key, e.g. "jevents" (lowercase letters, digits, underscore). */
    abstract public function getSource(): string;

    /** Name shown to the user. */
    abstract public function getLabel(): string;

    /** Element of the source component in #__extensions, e.g. "com_jevents". */
    abstract public function getElement(): string;

    /** True when the source tables exist. */
    abstract public function isAvailable(): bool;

    /**
     * Overview: ['lines' => string[], 'calendars' => [['id', 'label', 'events']], 'occurrences' => int].
     */
    abstract public function getSummary(): array;

    /** Normalised categories, parents before children, keyed by source id. */
    abstract public function loadCategories(): array;

    /** Normalised occurrences, in a stable order. */
    abstract public function loadOccurrences(): array;

    /** Short explanation of what is imported. */
    public function getDescription(): string
    {
        return '';
    }

    /** Media fields that this adapter can actually read from its source. */
    public function getMediaCapabilities(): array
    {
        return [
            'event_images' => false,
            'category_images' => false,
            'venue_images' => false,
            'event_attachments' => false,
        ];
    }

    /** Installed version of the source component. */
    public function getVersion(): string
    {
        return $this->getExtensionVersion($this->getElement());
    }

    /* ---- helpers for adapters ------------------------------------------ */

    protected function tableExists(string $table): bool
    {
        return \in_array($this->db->getPrefix() . $table, $this->db->getTableList(), true);
    }

    /** Check a source table's shape before running adapter queries. */
    protected function tableHasColumns(string $table, array $required): bool
    {
        if (!$this->tableExists($table)) {
            return false;
        }

        $columns = $this->db->getTableColumns($this->db->getPrefix() . $table);

        return !array_diff($required, array_keys($columns));
    }

    protected function optionalTableHasColumns(string $table, array $required): bool
    {
        return !$this->tableExists($table) || $this->tableHasColumns($table, $required);
    }

    protected function getSiteTimezone(): \DateTimeZone
    {
        try {
            return new \DateTimeZone((string) Factory::getApplication()->get('offset', 'UTC'));
        } catch (\Exception $e) {
            return new \DateTimeZone('UTC');
        }
    }

    /**
     * Split a timestamp in a source timezone into JEM fields in the site timezone.
     *
     * @return array{0: string, 1: string}  date, time
     */
    protected function toSiteParts(string $value, \DateTimeZone $from): array
    {
        $local = (new \DateTimeImmutable($value, $from))->setTimezone($this->getSiteTimezone());

        return [$local->format('Y-m-d'), $local->format('H:i:s')];
    }

    /** Convert a datetime in a source timezone to UTC SQL format. */
    protected function toUtc(?string $value, \DateTimeZone $from): ?string
    {
        if ($value === null || $value === '' || strpos($value, '0000-00-00') === 0) {
            return null;
        }

        return (new \DateTimeImmutable($value, $from))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    protected function getExtensionVersion(string $element, string $type = 'component'): string
    {
        $db = $this->db;
        $cache = (string) $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('manifest_cache'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('element') . ' = ' . $db->quote($element))
                ->where($db->quoteName('type') . ' = ' . $db->quote($type))
        )->loadResult();

        $data = json_decode($cache, true);

        return (string) ($data['version'] ?? '');
    }

    /**
     * Joomla core categories of an extension, normalised.
     */
    protected function loadJoomlaCategories(string $extension, string $colorParam = ''): array
    {
        $db = $this->db;
        $rows = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'parent_id', 'level', 'title', 'alias', 'description', 'access', 'published', 'params', 'language']))
                ->from($db->quoteName('#__categories'))
                ->where($db->quoteName('extension') . ' = ' . $db->quote($extension))
                ->where($db->quoteName('published') . ' IN (0, 1)')
                ->order($db->quoteName('lft'))
        )->loadObjectList();

        $categories = [];
        foreach ($rows as $row) {
            $params = json_decode((string) $row->params, true) ?: [];
            $color = $colorParam !== '' ? (string) ($params[$colorParam] ?? '') : '';
            if ($color !== '' && $color[0] !== '#') {
                $color = '#' . $color;
            }

            $categories[(string) $row->id] = [
                'src_id'      => (string) $row->id,
                'src_parent'  => isset($categories[(string) $row->parent_id]) ? (string) $row->parent_id : '',
                'level'       => (int) $row->level,
                'catname'     => (string) $row->title,
                'alias'       => (string) $row->alias,
                'description' => (string) $row->description,
                'access'      => (int) $row->access,
                'published'   => (int) $row->published,
                'color'       => $color,
                'language'    => (string) $row->language ?: '*',
                'image'       => (string) ($params['image'] ?? ''),
            ];
        }

        return $categories;
    }

    /**
     * "Name, Street, [postcode] City, Country" free text into venue fields.
     */
    protected function parseLocationText(string $location): ?array
    {
        $location = trim(strip_tags(html_entity_decode($location, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($location === '') {
            return null;
        }

        $parts = array_values(array_filter(array_map('trim', explode(',', $location)), 'strlen'));
        $country = \count($parts) > 1 ? $this->takeCountry($parts) : '';
        $venue = ['venue' => $parts[0], 'street' => '', 'postalCode' => '', 'city' => '', 'country' => $country];

        if (\count($parts) >= 3) {
            $venue['street'] = $parts[1];
            $venue['city'] = $parts[\count($parts) - 1];
        } elseif (\count($parts) === 2) {
            // "Hoofdstraat 12" is a street; "1234 AB Utrecht" is a city.
            $venue[preg_match('/^\D+\s\d+\s?[a-z]?$/iu', $parts[1]) ? 'street' : 'city'] = $parts[1];
        }

        return $this->splitPostalCode($venue);
    }

    /**
     * Remove a country from the end of a split address and return its ISO
     * code, or an empty string when the last part is not a country.
     *
     * @param  string[]  $parts
     */
    protected function takeCountry(array &$parts): string
    {
        $last = mb_strtolower(trim((string) end($parts)));
        $code = $this->countryNames()[$last] ?? '';

        // A city state is its own city: "Venue, Street, Luxembourg" keeps both.
        if ($code !== '' && !(\count($parts) <= 3 && \in_array($code, ['LU', 'MC', 'SG', 'SM', 'VA'], true))) {
            array_pop($parts);
        }

        return $code;
    }

    /**
     * Country names in English, in the site languages (with the PHP extension
     * intl) and the local names above. Two and three letter
     * codes are left out: "CA" at the end of an address is usually a state.
     *
     * @return array<string, string>  lower case name => ISO 3166 alpha-2 code
     */
    private function countryNames(): array
    {
        if ($this->countryNames !== null) {
            return $this->countryNames;
        }

        $this->countryNames = self::LOCAL_COUNTRY_NAMES;

        $db = $this->localDb;

        if (!\in_array($db->getPrefix() . 'jem_countries', $db->getTableList(), true)) {
            return $this->countryNames;
        }

        $languages = $this->getLanguageTags();

        foreach ($db->setQuery('SELECT iso2, name FROM ' . $db->quoteName('#__jem_countries'))->loadObjectList() as $row) {
            $code = strtoupper((string) $row->iso2);
            $this->countryNames[mb_strtolower((string) $row->name)] = $code;

            if (\extension_loaded('intl')) {
                foreach ($languages as $language) {
                    $this->countryNames[mb_strtolower((string) \Locale::getDisplayRegion('-' . $code, $language))] = $code;
                }
            }
        }

        // Also a state of the USA.
        unset($this->countryNames['georgia']);

        return $this->countryNames;
    }

    /** @return string[] */
    protected function getLanguageTags(): array
    {
        return array_values(array_unique(array_merge(['en-GB'], array_keys(LanguageHelper::getKnownLanguages(JPATH_SITE)))));
    }

    protected function splitPostalCode(array $venue): array
    {
        if (empty($venue['postalCode']) && preg_match('/^(\d{4}\s?[A-Z]{2}|\d{4,5})\s+(.+)$/u', (string) ($venue['city'] ?? ''), $m)) {
            $venue['postalCode'] = $m[1];
            $venue['city'] = $m[2];
        }

        return $venue;
    }
}
