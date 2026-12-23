{{--
    The events under the month each is next on. Sorted by that day here, as
    the feed puts a run already under way first, whenever it is next on.
--}}
@foreach ($events->sortBy('next_on')->groupBy(fn (array $event): string => $event['next_on']->format('F Y')) as $month => $monthEvents)
    <section class="gop-month">
        <h3 class="gop-month-name">{{ $month }}</h3>
        <ul class="gop-events" role="list">
            @foreach ($monthEvents as $event)
                <li class="gop-event @if ($event['sold_out']) is-sold-out @endif">
                    @include('embed.partials.elegant')
                </li>
            @endforeach
        </ul>
    </section>
@endforeach
