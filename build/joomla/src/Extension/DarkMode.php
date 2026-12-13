<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\DarkMode\Extension;

defined('_JEXEC') or exit;

use DarkMode\Joomla\Admin;
use DarkMode\Joomla\JoomlaPlatform;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
final class DarkMode extends CMSPlugin implements SubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            // YOOtheme boots on this event at Priority::HIGH. The dispatcher sorts listeners by
            // priority, so this runs after it whatever the plugin order in the admin.
            'onAfterInitialise' => ['onAfterInitialise', Priority::LOW],
            'onAjaxDarkmode' => 'onAjax',
        ];
    }

    public function onAfterInitialise(): void
    {
        // Our own classes are always autoloadable: the admin options field needs them even when
        // YOOtheme Pro is not booted in this request.
        require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

        // YOOtheme Pro is not installed: stay inert on the site.
        if (!class_exists(Application::class, false)) {
            return;
        }

        Application::getInstance()->load(dirname(__DIR__, 2) . '/modules/*/bootstrap.php');
    }

    /** Capture / remove / lightweight mode, posted by the options field's buttons. Redirects back to the options page. */
    public function onAjax(AjaxEvent $event): void
    {
        $app = $this->getApplication();
        $user = $app->getIdentity();

        if (!$app->isClient('administrator') || !$user || !$user->authorise('core.admin')) {
            throw new \RuntimeException('Not allowed.', 403);
        }

        if (!Session::checkToken('post')) {
            throw new \RuntimeException('Invalid security token. Reload the page and try again.', 403);
        }

        $input = $app->getInput();
        $action = (string) $input->post->getString('darkmode_action', '');
        $bases = $input->post->get('darkmode_base', [], 'array');
        $id = preg_match('/:(\d+)$/', $action, $m) ? $m[1] : '';

        [$type, $message] = (new Admin(new JoomlaPlatform()))->handle($action, is_array($bases) ? ($bases[$id] ?? null) : null);

        // Joomla prints system messages as HTML; messages carry style titles and exception texts.
        $app->enqueueMessage(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'), $type);
        $extensionId = (int) $input->post->getInt('extension_id', 0) ?: (int) $input->get->getInt('extension_id', 0);
        $app->redirect(Uri::base() . 'index.php?option=com_plugins&view=plugin&layout=edit&extension_id=' . ($extensionId ?: Admin::extensionId()));
    }
}
