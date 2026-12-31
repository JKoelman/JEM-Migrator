<?php
/**
 * @package    JEM Migrator
 * @copyright  (C) 2026 joomlaeventmanager.net
 * @license    https://www.gnu.org/licenses/gpl-3.0 GNU/GPL
 */

\defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;

/** @var \JemProject\Component\JemMigrator\Administrator\View\Othersite\HtmlView $this */

$tabs = $this->tabs;
$activeSource = '';
$runsActive = false;
$otherSiteActive = true;
require dirname(__DIR__) . '/navigation.php';

$fields = [
    'host' => ['text', 'COM_JEMMIGRATOR_OTHERSITE_HOST'],
    'user' => ['text', 'COM_JEMMIGRATOR_OTHERSITE_USER'],
    'password' => ['password', 'COM_JEMMIGRATOR_OTHERSITE_PASSWORD'],
    'database' => ['text', 'COM_JEMMIGRATOR_OTHERSITE_DATABASE'],
    'prefix' => ['text', 'COM_JEMMIGRATOR_OTHERSITE_PREFIX'],
];
?>
<h2 class="h4"><?php echo Text::_('COM_JEMMIGRATOR_OTHERSITE'); ?></h2>
<p><?php echo Text::_('COM_JEMMIGRATOR_OTHERSITE_DESC'); ?></p>
<ul>
    <li><?php echo Text::_('COM_JEMMIGRATOR_OTHERSITE_HELP_ACCOUNT'); ?></li>
    <li><?php echo Text::_('COM_JEMMIGRATOR_OTHERSITE_HELP_IMAGES'); ?></li>
    <li><?php echo Text::_('COM_JEMMIGRATOR_OTHERSITE_HELP_USERS'); ?></li>
</ul>
<form action="<?php echo Route::_('index.php?option=com_jemmigrator'); ?>" method="post" autocomplete="off" class="card">
    <div class="card-body">
        <?php foreach ($fields as $name => [$type, $label]) : ?>
            <div class="mb-3">
                <label class="form-label" for="os_<?php echo $name; ?>"><?php echo Text::_($label); ?></label>
                <input class="form-control" type="<?php echo $type; ?>" name="os_<?php echo $name; ?>" id="os_<?php echo $name; ?>"
                    autocomplete="<?php echo $type === 'password' ? 'new-password' : 'off'; ?>"
                    value="<?php echo \in_array($name, ['database', 'prefix'], true) ? $this->escape((string) ($this->config[$name] ?? '')) : ''; ?>"
                    <?php echo \in_array($name, ['database', 'prefix'], true) ? 'required' : ''; ?>>
            </div>
        <?php endforeach; ?>
        <div class="mb-3">
            <label class="form-label" for="os_timezone"><?php echo Text::_('COM_JEMMIGRATOR_OTHERSITE_TIMEZONE'); ?></label>
            <select class="form-select" name="os_timezone" id="os_timezone" aria-describedby="os_timezone_help">
                <?php foreach (\DateTimeZone::listIdentifiers() as $timezone) : ?>
                    <option <?php echo $timezone === ($this->config['timezone'] ?? $this->siteTimezone) ? 'selected' : ''; ?>><?php echo $this->escape($timezone); ?></option>
                <?php endforeach; ?>
            </select>
            <div class="form-text" id="os_timezone_help"><?php echo Text::_('COM_JEMMIGRATOR_OTHERSITE_TIMEZONE_DESC'); ?></div>
        </div>
        <input type="hidden" name="task" value="othersite.connect">
        <?php echo HTMLHelper::_('form.token'); ?>
        <button type="submit" class="btn btn-primary"><?php echo Text::_('COM_JEMMIGRATOR_OTHERSITE_CONNECT'); ?></button>
    </div>
</form>
