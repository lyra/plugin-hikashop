<?php
/**
 * Copyright © Lyra Network.
 * This file is part of PayZen plugin for HikaShop. See COPYING.md for license details.
 */

defined('_JEXEC') or die('Restricted access');

use Joomla\CMS\Factory;
use Joomla\CMS\User\UserFactoryInterface;

class PayzenCheckoutSession
{
    const KEY = 'payzen_checkout_users';

    public static function remember($app, $order)
    {
        if (empty($order->order_id)) {
            return;
        }

        $session = $app->getSession();
        $orders = $session->get(self::KEY, array());
        $orderId = (int) $order->order_id;
        unset($orders[$orderId]);

        // Bind the order to the identity authenticated in this checkout session.
        $identity = $app->getIdentity();
        $customerId = (int) ($order->customer->id ?? 0);
        if ($identity && (int) $identity->id > 0 && (int) $identity->id === $customerId) {
            $orders[$orderId] = $customerId;
        }

        $session->set(self::KEY, $orders);
    }

    public static function restore($app, $order, $plugin)
    {
        $session = $app->getSession();
        $orders = $session->get(self::KEY, array());
        $orderId = (int) $order->order_id;
        if (empty($orders[$orderId])) {
            return;
        }

        $customerId = (int) $orders[$orderId];
        $identity = $app->getIdentity();
        if ($identity && (int) $identity->id > 0 && (int) $identity->id !== $customerId) {
            $plugin->log('Cannot restore checkout user: a different user is logged in.', 'WARNING');
            return;
        }

        $user = Factory::getContainer()->get(UserFactoryInterface::class)->loadUserById($customerId);
        if (! $user || (int) $user->id !== $customerId || ! empty($user->block) ||
            ! $user->authorise('core.login.site')) {
            $plugin->log('Cannot restore checkout user: the account cannot log in.', 'WARNING');
            return;
        }

        $user->guest = 0;
        $app->loadIdentity($user);
        $session->set('user', $user);
        $app->setUserState('user', $user);

        // A verified return can restore the checkout identity only once.
        unset($orders[$orderId]);
        $session->set(self::KEY, $orders);
    }
}
