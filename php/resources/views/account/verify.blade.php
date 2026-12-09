{{-- H-03 Doğrulama kodu. Kodu gönderilen adres maskeli, kalan süre dakika olarak yazılır. --}}
@extends('layouts.app', ['title' => t('account.verify.title'), 'mainClass' => 'r-page'])
@section('content')
<x-kicker>{{ t('account.verify.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('account.verify.title') }}</h1>
<p class="r-body">{{ t('account.verify.sent', ['target' => $info['maskedTarget'], 'minutes' => $minutes]) }}</p>
@include('account.partials.code', ['submit' => t('account.verify.confirm'), 'back' => href('H-02'), 'backLabel' => t('account.verify.change'),
  'help' => t('account.verify.attempts', ['count' => $info['attemptsLeft']]), 'resend' => t('account.verify.resend')])
<p class="r-note">{{ t('account.verify.lock') }}</p>
@endsection
