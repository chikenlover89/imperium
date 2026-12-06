<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Models\DeviceReading;
use App\Services\EventService;
use App\Services\GaugeReader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ReadGaugeCamera extends Command
{
    protected $signature   = 'gauge:read';
    protected $description = 'Take a photo with the IP Webcam camera and read the dial thermometer';

    public const SNAPSHOT_PATH = 'gauge/latest.jpg';

    public function handle(GaugeReader $reader): int
    {
        $cfg = config('services.gauge_camera');
        $url = rtrim($cfg['url'], '/');

        $result = $this->captureAndRead($reader, $cfg, $url);
        if ($result === null) {
            return self::FAILURE;
        }

        $device = Device::firstOrCreate(
            ['ieee_address' => 'ipwebcam:' . parse_url($url, PHP_URL_HOST)],
            [
                'friendly_name' => $cfg['name'],
                'type'          => Device::TYPE_GAUGE_CAMERA,
                'model'         => 'IP Webcam',
                'description'   => 'Dial thermometer read from camera',
            ]
        );

        // ── Sanity check: boiler water can't jump far in a few minutes ──
        // A big jump is more likely a hand / shadow over the dial, so take a second shot to confirm.
        $last     = $device->latestReading;
        $lastTemp = $last?->raw_payload['temperature'] ?? null;
        $isRecent = $last && $last->created_at->diffInMinutes(now()) <= $cfg['jump_window_mins'];

        if ($lastTemp !== null && $isRecent && abs($result['value'] - $lastTemp) > $cfg['max_jump']) {
            $this->warn("Jump {$lastTemp} → {$result['value']}, taking a confirmation shot");
            sleep($cfg['confirm_delay_secs']);

            $confirm = $this->captureAndRead($reader, $cfg, $url);
            if ($confirm === null) {
                return self::FAILURE;
            }

            if (abs($confirm['value'] - $result['value']) > $cfg['confirm_tolerance']) {
                $this->warn("Not confirmed ({$result['value']} vs {$confirm['value']}), not storing");
                Log::warning('Gauge read jump not confirmed', [
                    'last'    => $lastTemp,
                    'first'   => $result['value'],
                    'confirm' => $confirm['value'],
                ]);
                return self::FAILURE;
            }

            $result = $confirm;
        }

        // ── Store like any other temperature sensor ──
        $device->markSeen();

        $reading = DeviceReading::create([
            'device_id'   => $device->id,
            'raw_payload' => [
                'temperature' => $result['value'],
                'angle'       => $result['angle'],
                'contrast'    => $result['contrast'],
            ],
            'created_at'  => now(),
        ]);

        app(EventService::class)->checkDeviceAlerts($device, $reading);

        return self::SUCCESS;
    }

    /**
     * Torch on + autofocus, take a shot, torch off, read the needle.
     * Returns null (already reported) if the camera failed or the needle wasn't clearly found.
     */
    private function captureAndRead(GaugeReader $reader, array $cfg, string $url): ?array
    {
        try {
            Http::timeout(5)->get("{$url}/enabletorch");
            Http::timeout(5)->get("{$url}/focus");
            sleep($cfg['settle_secs']);

            $response = Http::timeout(15)->get("{$url}/shot.jpg");
        } catch (\Throwable $e) {
            $this->error('Camera unreachable: ' . $e->getMessage());
            Log::warning('Gauge camera unreachable: ' . $e->getMessage());
            return null;
        } finally {
            try { Http::timeout(5)->get("{$url}/disabletorch"); } catch (\Throwable) {}
            try { Http::timeout(5)->get("{$url}/nofocus"); } catch (\Throwable) {}
        }

        if (! $response->ok()) {
            $this->error("Camera returned HTTP {$response->status()}");
            return null;
        }

        try {
            $result = $reader->read($response->body(), $cfg['calibration'], debug: true);
        } catch (\Throwable $e) {
            $this->error('Gauge read failed: ' . $e->getMessage());
            Log::warning('Gauge read failed: ' . $e->getMessage());
            return null;
        }

        Storage::disk('local')->put(self::SNAPSHOT_PATH, $result['debug']);

        $this->line("value={$result['value']} angle={$result['angle']} contrast={$result['contrast']}");

        if ($result['contrast'] < $cfg['min_contrast']) {
            $this->warn('Low confidence, not storing');
            Log::warning('Gauge read low confidence', array_diff_key($result, ['debug' => 1]));
            return null;
        }

        return $result;
    }
}
