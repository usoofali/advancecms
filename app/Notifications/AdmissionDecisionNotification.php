<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdmissionDecisionNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(
        public $applicant,
        public $status,
        public ?string $reason = null
    ) {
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
        $programName = $this->applicant->program?->name ?? 'selected';

        $portalUrl = route('applicant.portal', ['application_number' => $this->applicant->application_number]);

        if ($this->status === 'admitted') {
            $letterUrl = route('applicant.admission-letter', ['applicant' => $this->applicant->application_number]);

            return (new MailMessage)
                ->from((string) config('mail.from.address'), $institutionName)
                ->subject('['.$institutionName.'] Congratulations! Admission Offered')
                ->markdown('vendor.notifications.email', [
                    'brandName' => $institutionName,
                    'institution' => $institution,
                ])
                ->greeting('Dear '.$this->applicant->full_name.',')
                ->line('We are pleased to inform you that you have been offered provisional admission into '.$institutionName.' for the '.$programName.' program.')
                ->line('Your journey with us begins now. To formally accept this offer and complete your enrollment, please follow the steps below:')
                ->line('1. Log in to your application portal.')
                ->line('2. Pay the required admission and registration fees.')
                ->line('3. Complete your academic credential profile.')
                ->line('You can view and print your provisional admission letter directly via the link below:')
                ->line($letterUrl)
                ->action('Access Application Portal', $portalUrl)
                ->line('Failure to complete these steps within the stipulated time may lead to the forfeiture of this admission offer.')
                ->line('Once again, congratulations!')
                ->salutation('Best regards, '.$institutionName.' Admissions');
        }

        $mailMessage = (new MailMessage)
            ->from((string) config('mail.from.address'), $institutionName)
            ->subject('['.$institutionName.'] Admission Decision Notification')
            ->markdown('vendor.notifications.email', [
                'brandName' => $institutionName,
                'institution' => $institution,
            ])
            ->greeting('Dear '.$this->applicant->full_name.',')
            ->line('Thank you for your interest in '.$institutionName.'.')
            ->line('We regret to inform you that after a careful review of your application for the '.$programName.' program, we are unable to offer you admission at this time.');

        if ($this->reason) {
            $mailMessage->line('Reason for decision: '.$this->reason);
        }

        return $mailMessage
            ->line('We appreciate the time and effort you put into your application and wish you the best in your future academic endeavors.')
            ->action('View Application Status', $portalUrl)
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
