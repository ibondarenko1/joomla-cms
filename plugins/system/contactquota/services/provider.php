<?php

/**
 * @license GNU General Public License version 2 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\RateLimit\RateLimiter;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Plugin\System\ContactQuota\Extension\ContactQuota;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            $container->lazy(ContactQuota::class, static function (Container $container) {
                $plugin = new ContactQuota((array) PluginHelper::getPlugin('system', 'contactquota'));
                $plugin->setApplication(Factory::getApplication());
                $plugin->setLimiter($container->get(RateLimiter::class));

                return $plugin;
            })
        );
    }
};
