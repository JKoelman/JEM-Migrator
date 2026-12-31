<?php
/**
 * @package    JEM Migrator
 * @copyright  (C) 2026 joomlaeventmanager.net
 * @license    https://www.gnu.org/licenses/gpl-3.0 GNU/GPL
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var array $tabs Supported source tabs. */
/** @var string $activeSource Source selected for the current workspace or run list. */
/** @var bool $runsActive True on the import-run page. */
$otherSite = \JemProject\Component\JemMigrator\Administrator\Service\OtherSite::config();
$otherSiteError = \JemProject\Component\JemMigrator\Administrator\Service\SourceRegistry::error();
$otherSiteActive = $otherSiteActive ?? false;
?>
<?php if ($otherSite) : ?>
    <div class="alert <?php echo $otherSiteError === '' ? 'alert-info' : 'alert-danger'; ?> d-flex flex-wrap align-items-center gap-3">
        <span><?php echo $otherSiteError === ''
            ? Text::sprintf('COM_JEMMIGRATOR_OTHERSITE_ACTIVE', htmlspecialchars($otherSite['database'], ENT_QUOTES, 'UTF-8'), htmlspecialchars($otherSite['prefix'], ENT_QUOTES, 'UTF-8'))
            : htmlspecialchars($otherSiteError, ENT_QUOTES, 'UTF-8'); ?></span>
        <form action="<?php echo Route::_('index.php?option=com_jemmigrator'); ?>" method="post">
            <input type="hidden" name="task" value="othersite.disconnect">
            <?php echo \Joomla\CMS\HTML\HTMLHelper::_('form.token'); ?>
            <button type="submit" class="btn btn-sm btn-secondary"><?php echo Text::_('COM_JEMMIGRATOR_OTHERSITE_DISCONNECT'); ?></button>
        </form>
    </div>
<?php endif; ?>
<ul class="nav nav-tabs mb-3" aria-label="<?php echo Text::_('COM_JEMMIGRATOR_SOURCES'); ?>">
    <?php foreach ($tabs as $navKey => $navTab) : ?>
        <li class="nav-item">
            <?php if ($navTab['available']) : ?>
                <a class="nav-link <?php echo !$runsActive && $activeSource === $navKey ? 'active' : ''; ?>"
                    <?php echo !$runsActive && $activeSource === $navKey ? 'aria-current="page"' : ''; ?>
                    href="<?php echo Route::_('index.php?option=com_jemmigrator&view=source&source=' . rawurlencode($navKey)); ?>">
                    <?php echo htmlspecialchars($navTab['label'], ENT_QUOTES, 'UTF-8'); ?>
                </a>
            <?php elseif ($navTab['detected']) : ?>
                <a class="nav-link text-body-secondary" href="<?php echo Route::_('index.php?option=com_jemmigrator&view=runs&source=' . rawurlencode($navKey)); ?>"
                    title="<?php echo Text::_('COM_JEMMIGRATOR_SOURCE_READ_ONLY'); ?>">
                    <?php echo htmlspecialchars($navTab['label'], ENT_QUOTES, 'UTF-8'); ?>
                    <small>(<?php echo Text::_('COM_JEMMIGRATOR_READ_ONLY'); ?>)</small>
                </a>
            <?php else : ?>
                <span class="nav-link disabled text-body-secondary" aria-disabled="true"
                    title="<?php echo Text::_('COM_JEMMIGRATOR_SOURCE_UNAVAILABLE'); ?>">
                    <?php echo htmlspecialchars($navTab['label'], ENT_QUOTES, 'UTF-8'); ?>
                </span>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
    <li class="nav-item">
        <a class="nav-link <?php echo $runsActive ? 'active' : ''; ?>"
            <?php echo $runsActive ? 'aria-current="page"' : ''; ?>
            href="<?php echo Route::_('index.php?option=com_jemmigrator&view=runs' . ($activeSource !== '' ? '&source=' . rawurlencode($activeSource) : '')); ?>">
            <?php echo Text::_('COM_JEMMIGRATOR_RUNS'); ?>
        </a>
    </li>
    <?php if (\Joomla\CMS\Factory::getApplication()->getIdentity()->authorise('core.admin', 'com_jemmigrator')) : ?>
        <li class="nav-item">
            <a class="nav-link <?php echo $otherSiteActive ? 'active' : ''; ?>" <?php echo $otherSiteActive ? 'aria-current="page"' : ''; ?>
                href="<?php echo Route::_('index.php?option=com_jemmigrator&view=othersite'); ?>"><?php echo Text::_('COM_JEMMIGRATOR_OTHERSITE'); ?></a>
        </li>
    <?php endif; ?>
</ul>
