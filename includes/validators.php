<?php

const MALAYSIA_STATES = [
    'Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang',
    'Perak', 'Perlis', 'Pulau Pinang', 'Sabah', 'Sarawak', 'Selangor',
    'Terengganu', 'WP Kuala Lumpur', 'WP Labuan', 'WP Putrajaya'
];

function validate_profile_fields(array $input): array {
    $errors = [];

    $fullName = trim($input['full_name'] ?? '');
    if (!preg_match("/^[A-Za-z\s'\-\.@\/]{3,100}$/", $fullName)) {
        $errors['full_name'] = "Full name must be 3–100 characters (letters, spaces, and ' - . @ / only).";
    }

    $email = strtolower(trim($input['email'] ?? ''));
    if (strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address (max 100 characters).';
    }

    $phone = trim($input['phone'] ?? '');
    if (!preg_match('/^(?:\+60|0)1\d{8,9}$/', $phone)) {
        $errors['phone'] = 'Enter a valid Malaysian mobile number (e.g., 0128765432 or +60128765432).';
    }

    $address = trim($input['address_line'] ?? '');
    if (mb_strlen($address) < 10 || mb_strlen($address) > 200) {
        $errors['address_line'] = 'Delivery address must be 10–200 characters.';
    }

    $postcode = trim($input['postcode'] ?? '');
    if (!preg_match('/^\d{5}$/', $postcode)) {
        $errors['postcode'] = 'Postcode must be exactly 5 digits.';
    }

    $city = trim($input['city'] ?? '');
    if ($city === '' || mb_strlen($city) > 100) {
        $errors['city'] = 'City is required.';
    }

    $state = $input['state'] ?? '';
    if (!in_array($state, MALAYSIA_STATES, true)) {
        $errors['state'] = 'Please select a valid Malaysian state.';
    }

    return [$errors, [
        'full_name'    => $fullName,
        'email'        => $email,
        'phone'        => $phone,
        'address_line' => $address,
        'postcode'     => $postcode,
        'city'         => $city,
        'state'        => $state,
    ]];
}

function validate_password(string $password, string $confirm): ?string {
    $pattern = '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z\d]).{10,64}$/';
    if (!preg_match($pattern, $password)) {
        return 'Password must be 10–64 characters and include uppercase, lowercase, a number, and a special character.';
    }
    if ($password !== $confirm) {
        return 'Password confirmation does not match.';
    }
    return null;
}