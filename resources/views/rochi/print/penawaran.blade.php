@extends('rochi.print.layout')

@section('title', 'Penawaran')

@php
    $notes = ['validity', 'lead_time', 'payment_scheme', 'delivery_terms', 'warranty'];
@endphp

@section('content')
    <h1 class="sr-only">Surat penawaran {{ $letter->value('number') }}</h1>
    <p class="right">@if ($letter->shows('city')){{ $letter->mark('city') }}, @endif{{ $letter->mark('date') }}</p>
    <dl class="meta">
        <dt>{{ $letter->text('tag_number') }}</dt><dd>: {{ $letter->mark('number') }}</dd>
        @if ($letter->shows('reference'))
            <dt>{{ $letter->text('tag_reference') }}</dt><dd>: {{ $letter->mark('reference') }}</dd>
        @endif
        @if ($letter->shows('attachment'))
            <dt>{{ $letter->text('tag_attachment') }}</dt><dd>: {{ $letter->mark('attachment') }}</dd>
        @endif
        <dt>{{ $letter->text('tag_subject') }}</dt><dd class="subject">: {{ $letter->mark('subject') }}</dd>
    </dl>
    <div class="recipient">
        <p>{{ $letter->text('to') }}</p>
        @if ($letter->shows('attention'))<p><strong>{{ $letter->mark('attention') }}</strong></p>@endif
        <p><strong>{{ $letter->mark('party') }}</strong></p>
        @if ($letter->shows('address'))<p>{{ $letter->mark('address') }}</p>@endif
        <p>{{ $letter->text('place') }}</p>
    </div>
    <p>{{ $letter->text('greeting') }}</p>
    <p class="justify">{{ $letter->text('opening') }}</p>

    @include('rochi.print.items')

    @if (collect([...$notes, 'terms'])->contains(fn (string $key) => $letter->shows($key)))
        <div class="notes">
            <h2>{{ $letter->text('notes_title') }}</h2>
            <ul>
                @foreach ($notes as $key)
                    @if ($letter->shows($key))
                        <li><b>{{ $letter->text("label_{$key}") }}</b> {{ $letter->mark($key) }}</li>
                    @endif
                @endforeach
                @if ($letter->shows('terms'))
                    <li>{{ $letter->mark('terms') }}</li>
                @endif
            </ul>
        </div>
    @endif
    <div class="closing">
        <p class="justify contacts">{{ $letter->text('closing') }}</p>
        <div class="signatures single">
            <div>
                <p>{{ $letter->text('regards') }}<br><strong>{{ $letter->text('sign_company') }}</strong></p>
                @include('rochi.print.signature', ['key' => 'quotation'])
            </div>
        </div>
    </div>
@endsection
