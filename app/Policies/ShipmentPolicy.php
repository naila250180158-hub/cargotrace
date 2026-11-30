<?php

namespace App\Policies;

use App\Models\Shipment;
use App\Models\User;

/**
 * Who may do what with a shipment. Used by controllers (web AND API) via
 * Gate::authorize(...), so hiding a button is never the only protection.
 *
 *  admin    : everything
 *  operator : sees all shipments; changes only those they created or are assigned to
 *  customer : sees only their own shipments, changes nothing
 */
class ShipmentPolicy
{
    public function viewAny(User $user): bool
    {
        return true; // the list itself is scoped by Shipment::visibleTo()
    }

    public function view(User $user, Shipment $shipment): bool
    {
        return $user->isStaff() || $shipment->customer_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->isStaff();
    }

    public function update(User $user, Shipment $shipment): bool
    {
        return $user->isAdmin()
            || ($user->isOperator() && ($shipment->created_by === $user->id || $shipment->assigned_operator_id === $user->id));
    }

    public function delete(User $user, Shipment $shipment): bool
    {
        return $user->isAdmin();
    }

    public function addTracking(User $user, Shipment $shipment): bool
    {
        return $this->update($user, $shipment);
    }

    public function manageExceptions(User $user, Shipment $shipment): bool
    {
        return $this->update($user, $shipment);
    }
}
