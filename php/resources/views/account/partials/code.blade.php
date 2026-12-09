{{-- Kod adımı (H-03 ve H-10): kod formu ve "yeni kod" formu. --}}
<x-form :action="href('H-03')" name="code" :submit="$submit">
  <x-field name="code" :label="t('account.verify.code')" inputmode="numeric" autocomplete="one-time-code" maxlength="7" :help="$help ?? null" required />
  <x-slot:secondary><x-text-link :href="$back">{{ $backLabel }}</x-text-link></x-slot:secondary>
</x-form>
<x-form :action="href('H-03').'/yeniden'" name="resend">
  <x-slot:secondary><x-text-link submit>{{ $resend }}</x-text-link></x-slot:secondary>
</x-form>
