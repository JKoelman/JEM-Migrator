<?php
/**
 * @package    JEM Migrator
 * @copyright  (C) 2026 joomlaeventmanager.net
 * @license    https://www.gnu.org/licenses/gpl-3.0 GNU/GPL
 */

namespace JemProject\Component\JemMigrator\Administrator\Controller;

\defined('_JEXEC') or die;

use JemProject\Component\JemMigrator\Administrator\Service\OtherSite;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\Router\Route;

/** Choose the site that is read: this one, or another one through its database. */
class OthersiteController extends BaseController
{
    public function connect(): void
    {
        $this->assertAllowed();

        $post = $this->input->post;
        $config = ['password' => (string) $post->get('os_password', '', 'raw')];

        foreach (['host', 'user', 'database', 'prefix', 'timezone'] as $field) {
            $config[$field] = trim((string) $post->get('os_' . $field, '', 'raw'));
        }

        try {
            OtherSite::connect($config);
        } catch (\Throwable $e) {
            $this->finish('othersite', $e->getMessage(), 'error');
            return;
        }

        $this->reset();
        $this->finish('source', Text::sprintf('COM_JEMMIGRATOR_OTHERSITE_CONNECTED', $config['database'], $config['prefix']), 'message');
    }

    public function disconnect(): void
    {
        $this->assertAllowed();
        OtherSite::disconnect();
        $this->reset();
        $this->finish('source', Text::_('COM_JEMMIGRATOR_OTHERSITE_DISCONNECTED'), 'message');
    }

    private function assertAllowed(): void
    {
        $this->checkToken();

        if (!$this->app->getIdentity()->authorise('core.admin', 'com_jemmigrator')) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }
    }

    /** A preview or import of the previous source must not continue. */
    private function reset(): void
    {
        $this->app->setUserState(MigrateController::PREVIEW_STATE, null);
        $this->app->setUserState(MigrateController::PROGRESS_STATE, null);
    }

    private function finish(string $view, string $message, string $type): void
    {
        // Database errors may quote the input.
        $this->setRedirect(
            Route::_('index.php?option=com_jemmigrator&view=' . $view, false),
            htmlspecialchars($message, ENT_QUOTES, 'UTF-8'),
            $type
        );
    }
}
