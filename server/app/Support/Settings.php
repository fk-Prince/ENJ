<?php

namespace App\Support;

use App\Models\User;

/** The JSON in users.settings. A new setting only needs a line here, no migration. */
class Settings
{
    public const DEFAULTS = [
        'display' => [
            'auto_slide' => true,
            'notification_sound' => false,
        ],
        // Only the name after the address, so nobody can put another link on their profile.
        'social' => ['facebook' => null, 'instagram' => null, 'x' => null, 'linkedin' => null],
        'privacy' => [
            'friend_requests' => true,
            'messages' => true,
            'listed' => true,
            'show_portfolio' => false,
            'show_photos' => false,
        ],
    ];

    /** Everything, with the defaults filled in. */
    public static function of(User $user): array
    {
        return array_replace_recursive(self::DEFAULTS, $user->settings ?? []);
    }

    /** @param  string  $key  Like "privacy.messages" */
    public static function get(User $user, string $key): mixed
    {
        return data_get(self::of($user), $key);
    }

    /** Validation rules. Every setting may be left out. */
    public static function rules(): array
    {
        $rules = [];
        foreach (self::DEFAULTS as $group => $settings) {
            $rules[$group] = ['sometimes', 'array:'.implode(',', array_keys($settings))];
            foreach (array_keys($settings) as $name) {
                $rules["{$group}.{$name}"] = $group === 'social'
                    ? ['sometimes', 'nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/']
                    : ['sometimes', 'boolean'];
            }
        }

        return $rules;
    }
}
