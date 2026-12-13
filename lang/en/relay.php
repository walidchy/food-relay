<?php

return [
    'invalid_credentials' => 'The email or password is incorrect.',
    'donation_conflict' => 'This request already created a different donation.',
    'already_collected' => 'Collection has already been confirmed.',
    'allocation_conflict' => 'This request already created a different allocation.',
    'confirm_first' => 'Confirm collection before allocating this donation.',
    'available' => 'Available quantity is :quantity :unit.',
    'already_received' => 'A receipt has already been recorded.',
    'received_max' => 'Enter a quantity up to :quantity :unit.',
    'already_dispatched' => 'A departure and handoff note are already recorded for this delivery.',
    'dispatch_unavailable' => 'This delivery is unavailable for dispatch.',
    'already_cancelled' => 'This delivery has already been canceled with a different note.',
    'cancel_unavailable' => 'Only deliveries awaiting dispatch can be canceled.',
    'dispatch_first' => 'Record dispatch before confirming the receipt.',
    'pickup_collected' => 'Collection has already been recorded for this donation.',
    'pickup_changed' => 'Someone updated this pickup. Refresh the donation before changing the schedule.',
    'pickup_past' => 'Choose a pickup date of today or later.',
    'pickup_window_passed' => 'Choose a time window that ends in the future.',
    'already_resolved' => 'This discrepancy has already been resolved.',
    'no_shortage' => 'This delivery has no recorded shortage.',
    'units' => [
        'crates' => 'crate|crates',
        'boxes' => 'box|boxes',
        'items' => 'item|items',
        'kg' => 'kg',
    ],
];
