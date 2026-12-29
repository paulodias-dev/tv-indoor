<?php

namespace App\Notifications;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BillingReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Invoice $invoice, public string $type) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = match ($this->type) {
            'before_due' => 'Sua fatura TV Indoor vence em breve',
            'due' => 'Sua fatura TV Indoor venceu hoje',
            'grace' => 'Atenção: fatura TV Indoor em tolerância',
            'suspended' => 'Regularize sua assinatura TV Indoor',
            default => 'Atualização da fatura TV Indoor',
        };

        $message = (new MailMessage)->subject($subject)
            ->greeting('Olá!')
            ->line('Há uma atualização sobre a fatura '.$this->invoice->number.'.')
            ->line('Valor: R$ '.number_format($this->invoice->amount_cents / 100, 2, ',', '.'))
            ->line('Vencimento: '.$this->invoice->due_at?->timezone('America/Sao_Paulo')->format('d/m/Y H:i'));
        if ($this->invoice->payment_url) {
            $message->action('Acessar pagamento', $this->invoice->payment_url);
        }
        if ($this->invoice->pix_qr_code) {
            $message->line('O código Pix também está disponível no painel financeiro.');
        }

        return $message->salutation('Equipe TV Indoor');
    }
}
