{{-- H-05 Veli bilgisi: 18 yaş altı hesap veli onayı olmadan açılmaz (A2). --}}
@extends('layouts.app', ['title' => t('guardian.info.title'), 'mainClass' => 'r-page', 'noindex' => true])
@section('content')
<x-kicker>{{ t('guardian.info.kicker') }}</x-kicker>
<h1 class="r-title">{{ t('guardian.info.title') }}</h1>
<p class="r-body">{{ t('guardian.info.why') }}</p>
<p class="r-body">{{ t('guardian.info.sees') }}</p>
<p class="r-body">{{ t('guardian.info.closed') }}</p>
<x-form :action="href('H-05')" name="invite" :submit="t('guardian.info.send')">
  <x-field name="contact" :label="t('guardian.info.contact')" :help="$state['status'] === 'none' ? t('guardian.info.contactHelp') : t('guardian.info.contactChange')" autocomplete="off" maxlength="254" required/>
  <x-group name="relationship" :legend="t('guardian.info.relationship')">
    <x-check type="radio" name="relationship" value="mother" :label="t('guardian.info.mother')"/>
    <x-check type="radio" name="relationship" value="father" :label="t('guardian.info.father')"/>
    <x-check type="radio" name="relationship" value="legal_guardian" :label="t('guardian.info.legal_guardian')" :checked="true"/>
  </x-group>
</x-form>
@endsection
