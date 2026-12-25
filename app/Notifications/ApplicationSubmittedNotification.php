<?php

namespace App\Notifications;

use App\Models\Applicant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApplicationSubmittedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public Applicant $applicant)
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $this->applicant->loadMissing(['applicationForm.institution', 'institution', 'program']);

        $institution = $this->applicant->applicationForm?->institution ?? $this->applicant->institution;
        $institutionName = $institution?->name ?? config('app.name');

        return (new MailMessage)
            ->from((string) config('mail.from.address'), $institutionName)
            ->subject('['.$institutionName.'] Admission Application Received - '.$this->applicant->application_number)
            ->markdown('vendor.notifications.email', [
                'brandName' => $institutionName,
                'institution' => $institution,
            ])
            ->greeting('Hello '.$this->applicant->full_name.',')
            ->line('Your application for admission has been received successfully.')
            ->line('Application Reference: **'.$this->applicant->application_number.'**')
            ->line('Program: **'.($this->applicant->program?->name ?? 'N/A').'**')
            ->line('Institution: **'.$institutionName.'**')
            ->action('Access Applicant Dashboard', route('applicant.portal', $this->applicant->application_number))
            ->line('Please keep your application reference safe as you will need it to track your status and complete your registration.')
            ->line('Thank you for choosing us!')
            ->salutation('Best regards, '.$institutionName.' Admissions');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<int, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
