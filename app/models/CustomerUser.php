<?php

declare(strict_types=1);

/**
 * Polymorphic Customer account role (extends User).
 * Integrates seamlessly into MEMOLOG's existing authentication & dashboard architecture.
 */
class CustomerUser extends User
{
    public function getDashboardData(): array
    {
        $customerId = $this->getCustomerId() ?? 0;
        $orderModel = new CustomerOrder();
        $riderModel = new Rider();
        $notifModel = new OrderConversation();

        return [
            'mode' => 'Customer',
            'customer_id' => $customerId,
            'customer' => $customerId > 0 ? (new Customer())->find($customerId) : null,
            'active_orders' => $customerId > 0 ? $orderModel->getForCustomer($customerId, true) : [],
            'recent_orders' => $customerId > 0 ? array_slice($orderModel->getForCustomer($customerId, false), 0, 6) : [],
            'available_riders_count' => $riderModel->countAvailableNow(),
            'saved_addresses_count' => $customerId > 0 ? count((new CustomerAddress())->getForCustomer($customerId)) : 0,
            'unread_notifications' => $notifModel->getUnreadNotifications((int) ($this->getUserId() ?? 0), 8),
        ];
    }

    public function getMenuItems(): array
    {
        return [
            ['page' => 'dashboard', 'label' => 'Home', 'icon' => 'home'],
            ['page' => 'portal', 'label' => 'My Orders', 'icon' => 'notebook'],
            ['page' => 'portal&action=create', 'label' => 'New Order', 'icon' => 'box'],
            ['page' => 'portal&action=profile', 'label' => 'Profile & Addresses', 'icon' => 'user'],
        ];
    }
}
