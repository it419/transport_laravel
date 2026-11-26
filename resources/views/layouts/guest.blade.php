<!DOCTYPE html>
{{-- The sign-in page is always dark: one near-black canvas, whatever the theme setting. --}}
<html lang="en" class="h-full dark" style="--app-canvas: #05060a">
<head>
    @include('partials.head', ['title' => $title ?? 'Sign in'])
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-full bg-canvas font-sans text-ink antialiased">
    <div class="relative grid min-h-screen overflow-hidden lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">

        {{-- Ambient light: two slow glows behind everything --}}
        <div class="pointer-events-none absolute inset-0" aria-hidden="true">
            <div class="absolute -left-40 -top-40 h-[38rem] w-[38rem] rounded-full bg-gold-500/[0.09] blur-[120px] animate-glow-drift"></div>
            <div class="absolute -bottom-48 left-1/3 h-[42rem] w-[42rem] rounded-full bg-primary-600/[0.12] blur-[130px] animate-glow-drift [animation-delay:-9s]"></div>
            {{-- Dot grid, fading out towards the edges --}}
            <div class="absolute inset-0 opacity-[0.35] [background-image:radial-gradient(rgb(255_255_255/0.07)_1px,transparent_1px)] [background-size:28px_28px] [mask-image:radial-gradient(ellipse_at_30%_45%,black_20%,transparent_70%)]"></div>
        </div>

        {{-- Brand side (large screens): a live route map --}}
        <aside class="relative hidden flex-col justify-between p-10 lg:flex xl:p-14">
            @php
                // The route map. Each road: its path and where its stops are (as a fraction of its length).
                $roads = [
                    'a' => ['d' => 'M-40 690 C 120 640, 190 520, 330 520 S 520 400, 860 360', 'stops' => [0.42, 0.74]],
                    'b' => ['d' => 'M60 940 C 120 800, 280 770, 360 660 S 470 500, 840 470', 'stops' => [0.46]],
                    'c' => ['d' => 'M-40 300 C 100 330, 210 240, 330 270 S 560 210, 860 140', 'stops' => [0.40, 0.76]],
                    'd' => ['d' => 'M180 -40 C 220 120, 140 220, 330 270 S 380 430, 330 520', 'stops' => [0.58]],
                ];
                // Buses: [road, seconds per trip, start offset]. Each one halts briefly at every stop on its road.
                $buses = [['a', 26, -3], ['a', 26, -16], ['b', 30, -9], ['c', 28, -21], ['c', 28, -7], ['d', 22, -12]];
                $pause = 0.06; // share of the trip spent waiting at each stop
                $motion = function (array $stops) use ($pause): array {
                    $moving = 1 - count($stops) * $pause;
                    $points = ['0'];
                    $times = ['0'];
                    $waited = 0;
                    foreach ($stops as $at) {
                        $arrive = $at * $moving + $waited;
                        array_push($points, $at, $at);
                        array_push($times, round($arrive, 4), round($arrive + $pause, 4));
                        $waited += $pause;
                    }
                    $points[] = '1';
                    $times[] = '1';

                    return [implode(';', $points), implode(';', $times)];
                };
            @endphp
            <svg class="pointer-events-none absolute inset-0 h-full w-full" viewBox="0 0 800 900" preserveAspectRatio="xMidYMid slice" fill="none" aria-hidden="true" id="route-map">
                <defs>
                    @foreach ($roads as $key => $road)
                        <path id="road-{{ $key }}" d="{{ $road['d'] }}"/>
                    @endforeach
                    <radialGradient id="bus-glow"><stop offset="0" stop-color="#f4c66a" stop-opacity=".45"/><stop offset="1" stop-color="#f4c66a" stop-opacity="0"/></radialGradient>
                    {{-- Side-view school bus facing the direction of travel (+x), centred on its own middle --}}
                    <g id="bus-shape" transform="translate(-14 -7.5)">
                        <rect x="0.5" y="0.5" width="26" height="11" rx="2.5" fill="#e7aa3a"/>
                        <rect x="2.5" y="2.5" width="16" height="4" rx="1" fill="#0c1424" fill-opacity=".85"/>
                        <path d="M6.5 2.5v4M10.5 2.5v4M14.5 2.5v4" stroke="#e7aa3a" stroke-width=".8"/>
                        <rect x="20.5" y="2.5" width="4.5" height="5" rx="1" fill="#0c1424" fill-opacity=".85"/>
                        <rect x="0.5" y="8" width="26" height="1" fill="#fde7b0" fill-opacity=".55"/>
                        <circle cx="6.5" cy="11.5" r="2.4" fill="#05060a" stroke="#fde7b0" stroke-width=".9"/>
                        <circle cx="20.5" cy="11.5" r="2.4" fill="#05060a" stroke="#fde7b0" stroke-width=".9"/>
                        <circle cx="26" cy="9.5" r="1" fill="#fff"/>
                    </g>
                    {{-- The roads draw themselves in: a mask of the same paths, revealed start to end --}}
                    <mask id="roads-reveal" maskUnits="userSpaceOnUse" x="-100" y="-100" width="1000" height="1100">
                        @foreach ($roads as $key => $road)
                            <path d="{{ $road['d'] }}" pathLength="1" stroke="#fff" stroke-width="14" stroke-dasharray="1" fill="none" class="animate-draw" style="animation-delay: {{ 150 + $loop->index * 180 }}ms"/>
                        @endforeach
                    </mask>
                </defs>

                {{-- The roads: a faint solid line under a dotted centre line --}}
                <g mask="url(#roads-reveal)" stroke-linecap="round">
                    <g stroke="rgb(255 255 255 / 0.035)" stroke-width="7">
                        @foreach ($roads as $key => $road)<use href="#road-{{ $key }}"/>@endforeach
                    </g>
                    <g stroke="rgb(255 255 255 / 0.12)" stroke-width="1.5" stroke-dasharray="1 9">
                        @foreach ($roads as $key => $road)<use href="#road-{{ $key }}"/>@endforeach
                    </g>
                </g>

                {{-- Stops: placed on their road by the script below, pop in once the roads are drawn, then pulse --}}
                @foreach ($roads as $key => $road)
                    @foreach ($road['stops'] as $i => $at)
                        <g data-stop data-road="road-{{ $key }}" data-at="{{ $at }}" transform="translate(-100 -100)">
                            <circle r="9" fill="none" stroke="#e7aa3a" stroke-opacity=".55" class="motion-decor animate-pulse-ring" style="transform-box: fill-box; transform-origin: center; animation-delay: {{ -0.7 * ($loop->parent->index + $i) }}s"/>
                            <circle r="4" fill="#e7aa3a" class="animate-pop" style="transform-box: fill-box; transform-origin: center; animation-delay: {{ 1250 + ($loop->parent->index * 2 + $i) * 90 }}ms"/>
                        </g>
                    @endforeach
                @endforeach

                {{-- Buses roll in after the roads, then drive on, halting at each stop --}}
                <g class="motion-decor animate-fade-in [animation-delay:1.6s]">
                    @foreach ($buses as [$road, $seconds, $offset])
                        @php
                            [$keyPoints, $keyTimes] = $motion($roads[$road]['stops']);
                        @endphp
                        <g>
                            <circle r="20" fill="url(#bus-glow)"/>
                            <use href="#bus-shape"/>
                            <animateMotion dur="{{ $seconds }}s" begin="{{ $offset }}s" repeatCount="indefinite" rotate="auto"
                                           calcMode="linear" keyPoints="{{ $keyPoints }}" keyTimes="{{ $keyTimes }}"><mpath href="#road-{{ $road }}"/></animateMotion>
                        </g>
                    @endforeach
                </g>
            </svg>
            <script nonce="{{ Vite::cspNonce() }}">
                // Put each stop exactly on its road (the same length fraction the buses halt at).
                document.querySelectorAll('#route-map [data-stop]').forEach(function (stop) {
                    var road = document.getElementById(stop.dataset.road);
                    var point = road.getPointAtLength(road.getTotalLength() * parseFloat(stop.dataset.at));
                    stop.setAttribute('transform', 'translate(' + point.x + ' ' + point.y + ')');
                });
            </script>

            <img src="{{ asset('images/logo.png') }}" alt="Kalgidhar Society" class="relative h-11 w-auto self-start animate-fade-up">

            <div class="relative max-w-lg">
                <p class="text-xs font-semibold uppercase tracking-[0.2em] text-gold-400 animate-fade-up [animation-delay:120ms]">Kate Baa Transport</p>
                <h2 class="mt-4 text-4xl font-semibold leading-[1.1] tracking-tight text-white animate-fade-up [animation-delay:220ms] xl:text-5xl">
                    Every route.<br>Every vehicle.<br><span class="text-gold-300">Every day.</span>
                </h2>
                <p class="mt-5 max-w-md text-base leading-relaxed text-zinc-400 animate-fade-up [animation-delay:340ms]">
                    One place for the fleet, the people who run it and the academies it serves.
                </p>
                <ul class="mt-8 flex flex-wrap gap-2">
                    @foreach ([['bus', 'Fleet & documents'], ['calendar-check', 'Daily attendance'], ['fuel', 'Diesel & billing'], ['route', 'Routes & students']] as $i => [$icon, $label])
                        <li class="inline-flex items-center gap-2 rounded-full border border-white/10 bg-white/[0.04] px-3.5 py-1.5 text-sm text-zinc-300 backdrop-blur animate-fade-up" style="animation-delay: {{ 460 + $i * 90 }}ms">
                            <x-ui.icon :name="$icon" class="h-4 w-4 text-gold-400" />{{ $label }}
                        </li>
                    @endforeach
                </ul>
            </div>

            <p class="relative text-xs text-zinc-500 animate-fade-up [animation-delay:800ms]">© {{ now()->year }} Kalgidhar Society · Baru Sahib</p>
        </aside>

        {{-- Sign-in side --}}
        <main class="relative flex min-h-screen flex-col lg:min-h-0">
            {{-- Small screens: logo and a moving road line --}}
            <div class="relative overflow-hidden border-b border-white/5 px-5 pb-5 pt-6 lg:hidden">
                <img src="{{ asset('images/logo.png') }}" alt="Kalgidhar Society" class="h-9 w-auto animate-fade-up">
                <div class="relative mt-4 h-px w-full bg-white/10" aria-hidden="true">
                    <span class="motion-decor absolute -top-[13px] animate-bus-x drop-shadow-[0_0_8px_rgb(244_198_106/0.55)]"><x-brand.bus class="h-3.5 w-auto" /></span>
                </div>
            </div>

            <div class="flex flex-1 items-center justify-center px-5 py-10 sm:px-8">
                {{ $slot }}
            </div>

            <p class="pb-6 text-center text-xs text-zinc-500 lg:hidden">© {{ now()->year }} Kalgidhar Society · Baru Sahib</p>
        </main>
    </div>

</body>
</html>
