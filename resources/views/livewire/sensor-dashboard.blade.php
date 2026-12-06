<div wire:poll.30000ms>
    {{-- Stats --}}
    @php $unresolvedCount = $eventLogs->whereNull('resolved_at')->count(); @endphp
    <div class="stat-grid">
        @if ($unresolvedCount > 0)
            <div class="stat-card" style="--accent: var(--red); background: var(--red); border-color: var(--red);">
                <div class="stat-label" style="color: rgba(255,255,255,0.75);">Unresolved Events</div>
                <div class="stat-value" style="color: #fff;">{{ $unresolvedCount }}</div>
                <div class="stat-sub" style="color: rgba(255,255,255,0.65);">Require attention</div>
            </div>
        @endif
        <div class="stat-card" style="--accent: var(--green)">
            <div class="stat-label">Online</div>
            <div class="stat-value" style="color: var(--green)">{{ $stats['online'] }}</div>
            <div class="stat-sub">Reporting normally</div>
        </div>
        <div class="stat-card" style="--accent: var(--red)">
            <div class="stat-label">Offline</div>
            <div class="stat-value" style="color: var(--red)">{{ $stats['offline'] }}</div>
            <div class="stat-sub">No signal</div>
        </div>
        <div class="stat-card" style="--accent: var(--blue)">
            <div class="stat-label">Outside</div>
            @if ($weather)
                <div class="stat-value" style="color: var(--blue)">{{ round($weather['temperature_2m']) }}°</div>
                <div class="stat-sub">{{ $weatherDesc }} · {{ $weather['wind_speed_10m'] }} m/s</div>
            @else
                <div class="stat-value" style="color: var(--text-3)">--</div>
                <div class="stat-sub">Weather unavailable</div>
            @endif
        </div>
        <div class="stat-card" style="--accent: var(--orange)">
            <div class="stat-label">Average</div>
            <div class="stat-value" style="color: var(--orange)">
                {{ $stats['avg_temp'] !== null ? number_format($stats['avg_temp'], 1) . '°' : '--' }}
            </div>
            <div class="stat-sub">Across all sensors</div>
        </div>
    </div>

    {{-- Section header --}}
    <div class="section-header">
        <div class="section-title">Sensor Nodes</div>
    <div class="last-updated">
        Updated {{ $stats['updated']->format('H:i:s') }}
    </div>
    </div>

    {{-- Empty state --}}
    @if ($devices->isEmpty())
        <div class="empty-state">
            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.14 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/>
            </svg>
            <p>No devices found. Start <code>php artisan mqtt:subscribe</code> and ensure Zigbee2MQTT is running.</p>
        </div>

    {{-- Sensor cards --}}
    @else
        <div class="sensor-grid">
            @foreach ($devices as $device)
                @php
                    $reading = $device->latestReading;
                    $online  = $device->is_online;
                    $raw     = $reading?->raw_payload ?? [];

                    $isPlug        = $device->type === \App\Models\Device::TYPE_POWER_SWITCH;
                    $isWaterSensor = $device->type === \App\Models\Device::TYPE_WATER_SENSOR;
                    $isGauge       = $device->type === \App\Models\Device::TYPE_GAUGE_CAMERA;

                    $lq      = $raw['linkquality'] ?? 0;
                    $lqPct   = round($lq / 255 * 100);
                    $lqColor = match(true) {
                        $lq >= 200 => 'var(--green)',
                        $lq >= 140 => 'var(--yellow)',
                        $lq >= 80  => 'var(--orange)',
                        default    => 'var(--red)',
                    };
                    $lqLabel = $lq > 0 ? "{$lq} LQI" : 'N/A';

                    if (!$isPlug) {
                        $battery      = $raw['battery'] ?? null;
                        $batteryPct   = $battery ?? 0;
                        $batteryColor = match(true) {
                            $batteryPct > 50 => 'var(--green)',
                            $batteryPct > 20 => 'var(--yellow)',
                            default          => 'var(--red)',
                        };
                        $batteryLabel = $battery !== null ? $battery . ' %' : 'N/A';
                    }
                @endphp

                <div class="sensor-card {{ $online ? '' : 'offline' }}" x-data="{open:false}">
                    <div class="card-header">
                        <div class="card-meta">
                            <span class="card-id">{{ $device->model ?? 'Node #' . $device->id }}</span>
                            <span class="card-name">{{ $device->friendly_name }}</span>
                        </div>
                        <span class="status-chip {{ $online ? 'online' : 'offline' }}" wire:loading.remove>
                            <span class="status-dot"></span>
                            {{ $online ? 'Online' : 'Offline' }}
                        </span>
                        <span class="status-chip" wire:loading style="background:rgba(255,255,255,0.06);color:var(--text-2);">
                            <span class="status-dot" style="background:transparent;border:1.5px solid var(--text-2);border-top-color:transparent;animation:spin 0.7s linear infinite;"></span>
                            Syncing
                        </span>
                    </div>

                    <div class="card-body">
                        @if ($isPlug)
                            {{-- ── Smart Plug layout ── --}}
                            @php
                                $stateOn = ($raw['state'] ?? '') === 'ON';
                            @endphp
                            <div class="plug-top">
                                <div>
                                    <div class="reading-label" style="margin-bottom:6px;">Power</div>
                                    <div class="reading-value" style="font-size:28px;">
                                        {{ array_key_exists('power', $raw) ? number_format($raw['power'], 0) : '--' }}<span class="reading-unit">W</span>
                                    </div>
                                </div>
                                <div style="display:flex; gap:6px; align-items:flex-start;">
                                    @if ($isLocal)
                                        <button
                                            wire:click="resetEnergyCounter({{ $device->id }})"
                                            @click="setTimeout(() => $wire.$refresh(), 2000)"
                                            style="font-size:11px; padding:6px 10px; cursor:pointer; border:1px solid var(--border); border-radius:6px; background:transparent; color:var(--text-2);">
                                            Reset kWh
                                        </button>
                                        <button
                                            wire:click="togglePlug({{ $device->id }})"
                                            @click="setTimeout(() => $wire.$refresh(), 1000)"
                                            class="status-chip {{ $stateOn ? 'online' : 'offline' }}"
                                            style="font-size:13px; padding:6px 14px; cursor:pointer; border:none;">
                                            <span class="status-dot"></span>
                                            {{ $raw['state'] ?? '--' }}
                                        </button>
                                    @else
                                        <span class="status-chip {{ $stateOn ? 'online' : 'offline' }}" style="font-size:13px; padding:6px 14px;">
                                            <span class="status-dot"></span>
                                            {{ $raw['state'] ?? '--' }}
                                        </span>
                                    @endif
                                </div>
                            </div>

                            <div class="plug-stats">
                                <div class="plug-stat">
                                    <span class="reading-label">Voltage</span>
                                    <span class="plug-stat-value">{{ $raw['voltage'] ?? '--' }}<span class="reading-unit"> V</span></span>
                                </div>
                                <div class="plug-stat">
                                    <span class="reading-label">Current</span>
                                    <span class="plug-stat-value">{{ array_key_exists('current', $raw) ? number_format($raw['current'], 2) : '--' }}<span class="reading-unit"> A</span></span>
                                </div>
                                <div class="plug-stat">
                                    <span class="reading-label">Energy</span>
                                    <span class="plug-stat-value">{{ array_key_exists('energy', $raw) ? number_format($raw['energy'], 3) : '--' }}<span class="reading-unit"> kWh</span></span>
                                </div>
                            </div>

                            <div class="divider"></div>

                            {{-- Signal only --}}
                            <div class="meter-row">
                                <div class="meter-header">
                                    <div class="meter-left">
                                        <svg class="meter-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.14 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/></svg>
                                        <span class="meter-label">Signal</span>
                                    </div>
                                    <span class="meter-value" style="color: {{ $lqColor }}">{{ $lqLabel }}</span>
                                </div>
                                <div class="meter-track">
                                    <div class="meter-fill" style="width: {{ $lqPct }}%; background: {{ $lqColor }}"></div>
                                </div>
                            </div>

                            {{-- Last seen --}}
                            <div class="last-seen-row">
                                <div style="flex:1;"></div>
                                @if ($device->last_seen_at)
                                    <span class="last-seen">Last seen {{ $device->last_seen_at->diffForHumans() }}</span>
                                @endif
                            </div>

                        @elseif ($isWaterSensor)
                            {{-- ── Water Sensor layout ── --}}
                            @php
                                $leakDetected = (bool) ($raw['water_leak'] ?? false);
                                $batteryLow   = (bool) ($raw['battery_low'] ?? false);
                            @endphp
                            <div class="leak-box {{ $leakDetected ? 'leak' : 'clear' }}">
                                <div class="leak-icon">
                                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5S5 10 5 14.5a7 7 0 0014 0C19 10 12 3.5 12 3.5z"/></svg>
                                </div>
                                <div>
                                    <div class="reading-label">Water Leak</div>
                                    <div class="leak-value">{{ $leakDetected ? 'Leak Detected' : 'Clear' }}</div>
                                </div>
                            </div>

                            <div class="divider"></div>

                            {{-- Battery + Signal row --}}
                            <div style="display:flex; gap:12px; align-items:flex-end;">
                                <div class="meter-row" style="flex:1;">
                                    <div class="meter-header">
                                        <div class="meter-left">
                                            <svg class="meter-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="18" height="10" rx="2"/><path d="M22 11v2"/></svg>
                                            <span class="meter-label">Battery{{ $batteryLow ? ' · Low' : '' }}</span>
                                        </div>
                                        <span class="meter-value" style="color: {{ $batteryLow ? 'var(--red)' : $batteryColor }}">{{ $batteryLabel }}</span>
                                    </div>
                                    <div class="meter-track">
                                        <div class="meter-fill" style="width: {{ $batteryPct }}%; background: {{ $batteryLow ? 'var(--red)' : $batteryColor }}"></div>
                                    </div>
                                </div>

                                <div class="meter-row" style="flex:1;">
                                    <div class="meter-header">
                                        <div class="meter-left">
                                            <svg class="meter-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.14 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/></svg>
                                            <span class="meter-label">Signal</span>
                                        </div>
                                        <span class="meter-value" style="color: {{ $lqColor }}">{{ $lqLabel }}</span>
                                    </div>
                                    <div class="meter-track">
                                        <div class="meter-fill" style="width: {{ $lqPct }}%; background: {{ $lqColor }}"></div>
                                    </div>
                                </div>
                            </div>

                            {{-- Last seen --}}
                            <div class="last-seen-row">
                                <div style="flex:1;"></div>
                                @if ($device->last_seen_at)
                                    <span class="last-seen">Last seen {{ $device->last_seen_at->diffForHumans() }}</span>
                                @endif
                            </div>

                        @elseif ($isGauge)
                            {{-- ── Gauge Camera layout ── --}}
                            @php
                                $contrast      = $raw['contrast'] ?? null;
                                $confPct       = $contrast !== null ? min(100, round($contrast / 60 * 100)) : 0;
                                $confColor     = match(true) {
                                    $contrast === null => 'var(--red)',
                                    $contrast >= 40    => 'var(--green)',
                                    $contrast >= 25    => 'var(--yellow)',
                                    default            => 'var(--orange)',
                                };
                            @endphp
                            <div class="reading-box">
                                <div class="reading-header">
                                    <div class="reading-icon temp">
                                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 9V4a3 3 0 116 0v5a5 5 0 11-6 0z"/></svg>
                                    </div>
                                    <span class="reading-label">Temp</span>
                                </div>
                                @if (array_key_exists('temperature', $raw))
                                    <div class="reading-value" style="font-size:28px;">
                                        {{ number_format($raw['temperature'], 1) }}<span class="reading-unit">°C</span>
                                    </div>
                                @else
                                    <div class="reading-stale">No data</div>
                                @endif
                            </div>

                            <div class="divider"></div>

                            {{-- Read confidence --}}
                            <div class="meter-row">
                                <div class="meter-header">
                                    <div class="meter-left">
                                        <svg class="meter-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><circle cx="12" cy="13" r="3"/></svg>
                                        <span class="meter-label">Read confidence</span>
                                    </div>
                                    <span class="meter-value" style="color: {{ $confColor }}">{{ $contrast ?? 'N/A' }}</span>
                                </div>
                                <div class="meter-track">
                                    <div class="meter-fill" style="width: {{ $confPct }}%; background: {{ $confColor }}"></div>
                                </div>
                            </div>

                            {{-- Last seen + expand toggle --}}
                            <div class="last-seen-row">
                                <button class="expand-btn" @click="open=!open" :class="{open:open}" title="Show 24h history">
                                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                @if ($device->last_seen_at)
                                    <span class="last-seen">Last seen {{ $device->last_seen_at->diffForHumans() }}</span>
                                @endif
                            </div>

                        @else
                            {{-- ── Sensor layout ── --}}
                            <div class="readings">
                                <div class="reading-box">
                                    <div class="reading-header">
                                        <div class="reading-icon temp">
                                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 9V4a3 3 0 116 0v5a5 5 0 11-6 0z"/></svg>
                                        </div>
                                        <span class="reading-label">Temp</span>
                                    </div>
                                    @if (array_key_exists('temperature', $raw))
                                        <div class="reading-value">
                                            {{ number_format($raw['temperature'], 1) }}<span class="reading-unit">°C</span>
                                        </div>
                                    @else
                                        <div class="reading-stale">No data</div>
                                    @endif
                                </div>

                                <div class="reading-box">
                                    <div class="reading-header">
                                        <div class="reading-icon humid">
                                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5S5 10 5 14.5a7 7 0 0014 0C19 10 12 3.5 12 3.5z"/></svg>
                                        </div>
                                        <span class="reading-label">Humidity</span>
                                    </div>
                                    @if (array_key_exists('humidity', $raw))
                                        <div class="reading-value">
                                            {{ number_format($raw['humidity'], 1) }}<span class="reading-unit">%</span>
                                        </div>
                                    @else
                                        <div class="reading-stale">No data</div>
                                    @endif
                                </div>
                            </div>

                            <div class="divider"></div>

                            {{-- Battery + Signal row --}}
                            <div style="display:flex; gap:12px; align-items:flex-end;">
                                <div class="meter-row" style="flex:1;">
                                    <div class="meter-header">
                                        <div class="meter-left">
                                            <svg class="meter-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><rect x="2" y="7" width="18" height="10" rx="2"/><path d="M22 11v2"/></svg>
                                            <span class="meter-label">Battery</span>
                                        </div>
                                        <span class="meter-value" style="color: {{ $batteryColor }}">{{ $batteryLabel }}</span>
                                    </div>
                                    <div class="meter-track">
                                        <div class="meter-fill" style="width: {{ $batteryPct }}%; background: {{ $batteryColor }}"></div>
                                    </div>
                                </div>

                                <div class="meter-row" style="flex:1;">
                                    <div class="meter-header">
                                        <div class="meter-left">
                                            <svg class="meter-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.14 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/></svg>
                                            <span class="meter-label">Signal</span>
                                        </div>
                                        <span class="meter-value" style="color: {{ $lqColor }}">{{ $lqLabel }}</span>
                                    </div>
                                    <div class="meter-track">
                                        <div class="meter-fill" style="width: {{ $lqPct }}%; background: {{ $lqColor }}"></div>
                                    </div>
                                </div>
                            </div>

                            {{-- Last seen + expand toggle --}}
                            <div class="last-seen-row">
                                <button class="expand-btn" @click="open=!open" :class="{open:open}" title="Show 24h history">
                                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                @if ($device->last_seen_at)
                                    <span class="last-seen">Last seen {{ $device->last_seen_at->diffForHumans() }}</span>
                                @endif
                            </div>
                        @endif
                    </div>

                    {{-- Slide-out graph panel --}}
                    @php
                        $h24       = $device->deviceReadings;
                        $W         = 300;
                        $H         = 44;
                        $endTime   = now()->timestamp;
                        $startTime = $h24->isNotEmpty() ? $h24->first()->created_at->timestamp : $endTime;
                        $duration  = max($endTime - $startTime, 1);

                        // Timestamp-based sparkline: x maps to actual time, not index
                        $sparkPoints = function ($field) use ($h24, $W, $H, $startTime, $duration) {
                            $readings = $h24->filter(fn($r) => isset($r->raw_payload[$field]))->values();
                            if ($readings->count() < 2) return null;
                            $vals  = $readings->map(fn($r) => (float) $r->raw_payload[$field]);
                            $min   = $vals->min();
                            $max   = $vals->max();
                            $range = max($max - $min, 0.5);
                            $pts   = $readings->map(function ($r) use ($field, $W, $H, $startTime, $duration, $min, $range) {
                                $x = round(($r->created_at->timestamp - $startTime) / $duration * $W, 1);
                                $y = round($H - ((float) $r->raw_payload[$field] - $min) / $range * ($H - 6) - 3, 1);
                                return "{$x},{$y}";
                            })->implode(' ');
                            $firstX     = round(($readings->first()->created_at->timestamp - $startTime) / $duration * $W, 1);
                            $lastX      = round(($readings->last()->created_at->timestamp  - $startTime) / $duration * $W, 1);
                            $areaPoints = $pts . " {$lastX},{$H} {$firstX},{$H}";
                            return compact('pts', 'areaPoints', 'min', 'max');
                        };

                        $tempSpark = $sparkPoints('temperature');
                        $humSpark  = $sparkPoints('humidity');

                        // 2-hour clock-time boundaries within the actual data window
                        $axisLabels    = [];
                        $firstBoundary = (int) ceil($startTime / 7200) * 7200; // next 2h boundary
                        for ($t = $firstBoundary; $t <= $endTime; $t += 7200) {
                            $axisLabels[] = [
                                'pct'   => round(($t - $startTime) / $duration * 100, 2),
                                'gx'    => round(($t - $startTime) / $duration * $W,  1),
                                'label' => now()->setTimestamp($t)->setTimezone('Europe/Riga')->format('H'),
                            ];
                        }
                    @endphp

                    <div class="graph-panel" :style="open ? 'grid-template-rows:1fr' : 'grid-template-rows:0fr'">
                        <div style="overflow:hidden;">
                            <div class="graph-inner">
                                @if ($isGauge && $isLocal)
                                    <template x-if="open">
                                        <img src="/gauge/snapshot?t={{ $device->last_seen_at?->timestamp }}" alt="Latest gauge shot"
                                             style="display:block; width:100%; max-width:240px; margin:0 auto 8px; border-radius:6px; image-rendering:auto;">
                                    </template>
                                @endif

                                @if ($tempSpark)
                                    <div class="sparkline-section">
                                        <div class="sparkline-header">
                                            <span class="sparkline-title" style="color:var(--orange)">Temperature</span>
                                            <span class="sparkline-range">{{ $tempSpark['min'] }}° – {{ $tempSpark['max'] }}°C</span>
                                        </div>
                                        <svg viewBox="0 0 {{ $W }} {{ $H }}" preserveAspectRatio="none" class="sparkline-svg">
                                            @foreach ($axisLabels as $lbl)
                                                <line x1="{{ $lbl['gx'] }}" y1="0" x2="{{ $lbl['gx'] }}" y2="{{ $H }}" stroke="rgba(255,255,255,0.05)" stroke-width="0.8"/>
                                            @endforeach
                                            <polygon points="{{ $tempSpark['areaPoints'] }}" fill="var(--orange)" fill-opacity="0.10"/>
                                            <polyline points="{{ $tempSpark['pts'] }}" fill="none" stroke="var(--orange)" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round"/>
                                        </svg>
                                    </div>
                                @endif

                                @if ($humSpark)
                                    <div class="sparkline-section">
                                        <div class="sparkline-header">
                                            <span class="sparkline-title" style="color:var(--blue)">Humidity</span>
                                            <span class="sparkline-range">{{ $humSpark['min'] }}% – {{ $humSpark['max'] }}%</span>
                                        </div>
                                        <svg viewBox="0 0 {{ $W }} {{ $H }}" preserveAspectRatio="none" class="sparkline-svg">
                                            @foreach ($axisLabels as $lbl)
                                                <line x1="{{ $lbl['gx'] }}" y1="0" x2="{{ $lbl['gx'] }}" y2="{{ $H }}" stroke="rgba(255,255,255,0.05)" stroke-width="0.8"/>
                                            @endforeach
                                            <polygon points="{{ $humSpark['areaPoints'] }}" fill="var(--blue)" fill-opacity="0.10"/>
                                            <polyline points="{{ $humSpark['pts'] }}" fill="none" stroke="var(--blue)" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round"/>
                                        </svg>
                                    </div>
                                @endif

                                @if (!$tempSpark && !$humSpark)
                                    <div class="sparkline-empty">No data for the last 24 hours</div>
                                @endif

                                {{-- X-axis: actual clock hours every 2h within data range --}}
                                <div style="position:relative; height:13px; margin-top:1px;">
                                    @foreach ($axisLabels as $lbl)
                                        <span style="position:absolute; left:{{ $lbl['pct'] }}%; transform:translateX(-50%); font-size:9px; color:var(--text-3); line-height:1; white-space:nowrap;">{{ $lbl['label'] }}</span>
                                    @endforeach
                                    <span style="position:absolute; right:0; font-size:9px; color:var(--text-3); line-height:1;"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Event History --}}
    <div class="section-header" style="margin-top:32px;">
        <div class="section-title">Event History</div>
    </div>

    @if ($eventLogs->isEmpty())
        <div class="empty-state">
            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z"/>
            </svg>
            <p>No events have fired yet.</p>
        </div>
    @else
        <div class="event-log-list">
            @foreach ($eventLogs as $log)
                <div class="event-log-card" :class="resolved ? 'resolved' : ''"
                     x-data="{confirming: false, resolved: {{ $log->resolved_at ? 'true' : 'false' }}}"
                     wire:key="log-{{ $log->id }}">
                    <div class="event-log-left">
                        {{-- Resolve button / confirmed checkmark --}}
                        @if ($isLocal)
                            <button class="resolve-btn checked" x-show="resolved" disabled title="Resolved">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                            <button class="resolve-btn" x-show="!resolved && !confirming" @click="confirming = true" title="Mark as resolved">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                            <div class="resolve-confirm" x-show="!resolved && confirming" x-transition.duration.150ms>
                                <span>Resolve?</span>
                                <button class="confirm-yes" @click="resolved = true; confirming = false; $wire.resolveLog({{ $log->id }})">Yes</button>
                                <button class="confirm-no"  @click="confirming = false">No</button>
                            </div>
                        @else
                            <button class="resolve-btn checked" x-show="resolved" disabled title="Resolved">
                                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                            </button>
                        @endif

                        <div class="event-log-info">
                            <span class="event-log-name">{{ $log->event?->name ?? 'Unknown event' }}</span>
                            @if ($log->context)
                                <span class="event-log-context">
                                    @foreach ($log->context as $key => $value)
                                        @php
                                            $label   = ucwords(str_replace('_', ' ', $key));
                                            $display = $value;
                                            if (str_contains($key, '_at') || str_contains($key, 'date')) {
                                                try { $display = \Carbon\Carbon::parse($value)->setTimezone('Europe/Riga')->format('Y-m-d H:i:s'); } catch (\Throwable) {}
                                            }
                                        @endphp
                                        <span>{{ $label }}: {{ $display }}</span>
                                    @endforeach
                                </span>
                            @endif
                        </div>
                    </div>
                    <div class="event-log-right">
                        <span class="event-log-type {{ $log->event?->type }}">{{ $log->event?->type ?? '—' }}</span>
                        <span class="event-log-time">{{ $log->occurred_at->diffForHumans() }}</span>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
