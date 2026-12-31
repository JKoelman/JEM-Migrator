<?php
/**
 * @package    JEM Migrator
 * @copyright  (C) 2026 joomlaeventmanager.net
 * @license    https://www.gnu.org/licenses/gpl-3.0 GNU/GPL
 */

namespace JemProject\Component\JemMigrator\Administrator\View\Othersite;

\defined('_JEXEC') or die;

use JemProject\Component\JemMigrator\Administrator\Service\OtherSite;
use JemProject\Component\JemMigrator\Administrator\Service\SourceRegistry;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Toolbar\ToolbarHelper;

class HtmlView extends BaseHtmlView
{
    protected array $tabs = [];

    protected array $config = [];

    protected string $siteTimezone = 'UTC';

    public function display($tpl = null)
    {
        $app = Factory::getApplication();

        if (!$app->getIdentity()->authorise('core.admin', 'com_jemmigrator')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $this->tabs = SourceRegistry::tabs();
        $this->config = OtherSite::config();
        $this->siteTimezone = (string) $app->get('offset', 'UTC');
        ToolbarHelper::title(Text::_('COM_JEMMIGRATOR') . ': ' . Text::_('COM_JEMMIGRATOR_OTHERSITE'), 'calendar');

        parent::display($tpl);
    }
}
