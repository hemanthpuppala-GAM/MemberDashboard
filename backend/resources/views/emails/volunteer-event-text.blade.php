Namaste {!! $greeting !!},

{!! $line !!}
@if ($note)

{!! $note !!}
@endif

@foreach ($rows as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach

@foreach ($buttons as $b)
{!! $b['label'] !!}: {!! $b['url'] !!}
@endforeach

Golden Age Wisdom seva team
