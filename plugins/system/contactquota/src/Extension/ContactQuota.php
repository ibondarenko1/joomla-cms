<?php

/**
 * @license GNU General Public License version 2 or later
 */

namespace Joomla\Plugin\System\ContactQuota\Extension;

use Joomla\CMS\Event\Contact\ValidateContactEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\RateLimit\RateLimiter;
use Joomla\CMS\RateLimit\Window;
use Joomla\Event\SubscriberInterface;

\defined('_JEXEC') or die;

final class ContactQuota extends CMSPlugin implements SubscriberInterface
{
    protected $autoloadLanguage = true;

    private RateLimiter $limiter;

    public function setLimiter(RateLimiter $limiter): void
    {
        $this->limiter = $limiter;
    }

    public static function getSubscribedEvents(): array
    {
        return ['onValidateContact' => 'validateContact'];
    }

    public function validateContact(ValidateContactEvent $event): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('site')) {
            return;
        }

        $peer    = (string) $app->getInput()->server->getString('REMOTE_ADDR', '');
        $siteKey = (string) $app->get('secret', '');

        if ($peer === '' || $siteKey === '') {
            $event->addResult(new \RuntimeException(Text::_('PLG_SYSTEM_CONTACTQUOTA_UNAVAILABLE')));

            return;
        }

        $subject = hash_hmac('sha256', 'contactquota/' . $peer, $siteKey);
        $action  = 'com_contact.submit.' . (int) $event->getContact()->id;

        try {
            $window = new Window((int) $this->params->get('limit', 5), 60, true);
            if (random_int(1, 100) === 1) {
                $this->limiter->prune();
            }

            $allowed = $this->limiter->consume($action, $subject, $window);
        } catch (\Throwable $e) {
            $event->addResult(new \RuntimeException(Text::_('PLG_SYSTEM_CONTACTQUOTA_UNAVAILABLE')));

            return;
        }

        if (!$allowed) {
            $event->addResult(new \RuntimeException(Text::_('PLG_SYSTEM_CONTACTQUOTA_LIMIT')));
        }
    }
}
