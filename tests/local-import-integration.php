<?php
/**
 * @package    JEM Migrator
 * @copyright  (C) 2026 joomlaeventmanager.net
 * @license    https://www.gnu.org/licenses/gpl-3.0 GNU/GPL
 *
 * Imports a few test events with a local image into JEM and undoes them again.
 * Use a disposable local test site only: it writes and deletes JEM records.
 * Usage: php tests/local-import-integration.php <test-site-root>
 */

declare(strict_types=1);

$site = realpath((string) ($argv[1] ?? ''));

if ($site === false || !is_file($site . '/configuration.php')) {
    fwrite(STDERR, "Provide a local Joomla test site root.\n");
    exit(1);
}

const _JEXEC = 1;
define('JPATH_BASE', $site);
$_SERVER['HTTP_HOST'] = 'localhost';
require_once $site . '/includes/defines.php';
require_once $site . '/includes/framework.php';

use Joomla\Plugin\Jem\Import\Service\BatchFailure;
use Joomla\Plugin\Jem\Import\Service\BatchNormaliser;
use Joomla\Plugin\Jem\Import\Service\ImportService;

$container = \Joomla\CMS\Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');
// The JEM tables read the request input, which the console application lacks.
$app = $container->get(\Joomla\CMS\Application\AdministratorApplication::class);
\Joomla\CMS\Factory::$application = $app;
\Joomla\CMS\Factory::$language = $container->get(\Joomla\CMS\Language\LanguageFactoryInterface::class)->createLanguage('en-GB');
$app->loadLanguage(\Joomla\CMS\Factory::$language);
$app->loadIdentity($container->get(\Joomla\CMS\User\UserFactoryInterface::class)->loadUserById(0));
$app->createExtensionNamespaceMap();
$db = $container->get('DatabaseDriver');

// The same JEM classes that the import plugin loads.
require_once $site . '/components/com_jem/factory.php';
$plugin = dirname(__DIR__) . '/src/plg_jem_import';
$app->getLanguage()->load('plg_jem_import', $plugin, 'en-GB', true);

foreach (['BatchNormaliser', 'LocalImageSource', 'ImageTransfer', 'VenueIdentity', 'ImportService', 'BatchFailure'] as $class) {
    require_once $plugin . '/src/Service/' . $class . '.php';
}

foreach (['helpers/helper', 'helpers/countries', 'classes/config.class', 'classes/image.class', 'classes/eventimagepath.class',
    'classes/venueimagepath.class', 'classes/categoryimagepath.class', 'classes/imagepublicationpolicy.class', 'classes/output.class',
    'classes/user.class', 'classes/attachment.class', 'classes/categories.class'] as $file) {
    require_once $site . '/components/com_jem/' . $file . '.php';
}

foreach (['classes/admin.class', 'helpers/helper', 'helpers/importsecurity'] as $file) {
    require_once $site . '/administrator/components/com_jem/' . $file . '.php';
}

\Joomla\CMS\Table\Table::addIncludePath($site . '/administrator/components/com_jem/tables');

$source = 'jemmigrator_test';
$failed = 0;
$check = static function (string $name, bool $ok, string $detail = '') use (&$failed): void {
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok || $detail === '' ? '' : ': ' . $detail) . PHP_EOL;
};

$images = $site . '/images/jemmigrator-test';
@mkdir($images);
$draw = static function (string $file, int $width, int $height): void {
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 40, 90, 160));
    imagejpeg($image, $file);
};
$draw($images . '/good.jpg', 1200, 800);
$draw($images . '/small.jpg', 40, 30);
file_put_contents($images . '/text.jpg', 'this is not an image');

$batch = static function (array $events, bool $last, int $runId = 0, bool $dryRun = false) use ($source): array {
    return BatchNormaliser::normalise([
        'format_version' => 2, 'source' => $source, 'label' => 'Integration test', 'run_id' => $runId,
        'dry_run' => $dryRun, 'last_batch' => $last,
        'options' => ['category_mode' => 'tree', 'parent_catid' => 1, 'create_venues' => 1, 'copy_images' => 1],
        'categories' => [['ref' => 'cat', 'title' => 'Migrator integration test', 'access' => 1, 'published' => 1]],
        'events' => $events,
    ]);
};
$event = static function (string $ref, array $extra = []): array {
    return $extra + [
        'ref' => $ref, 'title' => 'Migrator test ' . $ref, 'dates' => '2030-05-01', 'times' => '19:30:00',
        'published' => 1, 'access' => 1, 'category_refs' => ['cat'],
    ];
};
$runs = [];

try {
    // Issue 1, point 3: the second save of an event with an image.
    try {
        $service = new ImportService($db, 0);
        $long = str_repeat('Long title ', 15) . 'end';
        $result = $service->processBatch($batch([
            $event('image', ['image_intro' => 'images/jemmigrator-test/good.jpg', 'image_full' => 'images/jemmigrator-test/good.jpg']),
            $event('long', ['title' => $long, 'venue' => [
                'name' => 'Migrator test venue', 'city' => 'Utrecht', 'country' => 'NL',
                'image' => 'images/jemmigrator-test/good.jpg',
            ]]),
        ], true));
        $runs[] = (int) $result['run_id'];
        $row = $db->setQuery('SELECT * FROM #__jem_events WHERE id = ' . (int) $result['rows'][0]['jem_id'])->loadObject();
        $check('event with a local image is imported', $row && $row->datimage !== '' && $row->fullimage !== '' && (int) $row->published === 1);
        $check('image import does not look like an edit', $row && $row->modified === null);
        $row = $db->setQuery('SELECT title FROM #__jem_events WHERE id = ' . (int) $result['rows'][1]['jem_id'])->loadObject();
        $venue = $db->setQuery('SELECT * FROM #__jem_venues WHERE venue = ' . $db->quote('Migrator test venue'))->loadObject();
        $check('venue with a local image is imported', $venue && $venue->locimage !== '' && (int) $venue->published === 1);
        $check('title up to 255 characters is kept', $row && $row->title === $long, (string) ($row->title ?? ''));
    } catch (BatchFailure $e) {
        $runs[] = $e->getRunId();
        $check('event with a local image is imported', false, $e->getMessage());
    }

    // Point 8: say why an image was refused.
    $result = (new ImportService($db, 0))->processBatch($batch([
        $event('small', ['image_intro' => 'images/jemmigrator-test/small.jpg']),
        $event('text', ['image_intro' => 'images/jemmigrator-test/text.jpg']),
    ], true, 0, true));
    $small = implode(' ', $result['rows'][0]['notes']);
    $text = implode(' ', $result['rows'][1]['notes']);
    $check('refused image names its size', str_contains($small, '40') && str_contains($small, 'small.jpg'), $small);
    $check('refused image names its type problem', str_contains($text, 'text.jpg') && $text !== $small, $text);

    // Point 4: a run left behind by a closed browser.
    $result = (new ImportService($db, 0))->processBatch($batch([$event('stuck')], false));
    $runId = (int) $result['run_id'];
    $runs[] = $runId;
    $service = new ImportService($db, 0);
    $listed = array_column($service->listRuns($source), null, 'id')[$runId];
    $check('running run can be stopped from the list', $listed['state'] === 'running' && !empty($listed['can_stop']) && !$listed['can_undo']);
    $service->stopRun($runId);
    $listed = array_column($service->listRuns($source), null, 'id')[$runId];
    $check('stopped run can be undone', $listed['state'] === 'stopped' && empty($listed['can_stop']) && $listed['can_undo']);
    // An undo that needs several requests continues where it stopped.
    $service->undoRun($runId);
    array_pop($runs);
    $result = $service->processBatch($batch([$event('one'), $event('two'), $event('three')], true));
    $runId = (int) $result['run_id'];
    $runs[] = $runId;
    $steps = 0;
    $removed = 0;

    do {
        // A limit in the past: every call removes exactly one record.
        $undo = $service->undoRun($runId, -1);
        $removed += $undo['counts']['events'];
        $listed = array_column($service->listRuns($source), null, 'id')[$runId];
        $steps++;
    } while (!$undo['done'] && $listed['state'] === 'undoing' && $listed['can_undo'] && $steps < 20);

    array_pop($runs);
    $check('undo in steps removes everything', $undo['done'] && $steps > 3 && $removed === 3 && $listed['state'] === 'undone', "$steps steps, $removed events");
} finally {
    foreach (array_reverse($runs) as $runId) {
        try {
            $undo = (new ImportService($db, 0))->undoRun($runId);
            $check('run #' . $runId . ' is undone completely', $undo['counts']['kept'] === 0, json_encode($undo['counts']));
        } catch (\Throwable $e) {
            $check('run #' . $runId . ' is undone completely', false, $e->getMessage());
        }
    }

    $left = (int) $db->setQuery('SELECT COUNT(*) FROM #__jem_events WHERE title LIKE ' . $db->quote('Migrator test %'))->loadResult()
        + (int) $db->setQuery('SELECT COUNT(*) FROM #__jem_categories WHERE catname = ' . $db->quote('Migrator integration test'))->loadResult();
    $check('no test records remain', $left === 0);

    foreach (['good.jpg', 'small.jpg', 'text.jpg'] as $file) {
        @unlink($images . '/' . $file);
    }

    @rmdir($images);
}

exit($failed ? 1 : 0);
