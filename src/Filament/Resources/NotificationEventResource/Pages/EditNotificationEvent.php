<?php

namespace Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationEventResource\Pages;

use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Usamamuneerchaudhary\Notifier\Filament\Resources\NotificationEventResource;
use Usamamuneerchaudhary\Notifier\Models\NotificationEvent;

class EditNotificationEvent extends EditRecord
{
    protected static string $resource = NotificationEventResource::class;

    /**
     * Flatten the settings for the key/value editor.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['settings'] = NotificationEvent::settingsToFormState($data['settings'] ?? null);

        return $data;
    }

    /**
     * Store the key/value settings in the shape the package reads.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['settings'] = NotificationEvent::settingsFromFormState($data['settings'] ?? null);

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
