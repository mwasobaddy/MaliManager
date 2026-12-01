<?php

namespace App\Http\Requests\Settings;

use App\Models\Notification;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Guards notification preferences: any signed-in user edits only their
 * own channels, one event at a time.
 */
class UpdateNotificationPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'preferences' => ['required', 'array'],
            'preferences.*' => ['required', Rule::in(['auto', 'mail', 'sms'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function preferences(): array
    {
        return collect($this->validated()['preferences'])
            ->only(Notification::EVENTS)
            ->map(fn ($channel): string => (string) $channel)
            ->all();
    }
}
