<?php

namespace Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationEventResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationEventResource;
use Usamamuneerchaudhary\Notifier\Models\NotificationEvent;

class CreateNotificationEvent extends CreateRecord
{
    protected static string $resource = NotificationEventResource::class;

    /**
     * Store the key/value settings in the shape the package reads.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['settings'] = NotificationEvent::settingsFromFormState($data['settings'] ?? null);

        return $data;
    }
}
