# Boiler Gauge

Reads the round dial thermometer on the boiler pipe using an old Android phone running the **IP Webcam** app, and stores the value like any other temperature sensor.

## How it works

Every 3 minutes the scheduler runs `php artisan gauge:read`:

1. Turns on the phone's flashlight and triggers autofocus, waits 3 s for exposure to settle.
2. Grabs `/shot.jpg`, then turns the flashlight and focus back off (always, even on errors).
3. Casts rays from the needle pivot across the scale and picks the darkest one as the needle; its angle is converted to °C (0–120).
4. Saves an annotated crop of the gauge (detected needle in red).
5. Rejects the reading if the needle doesn't stand out clearly (`contrast` < 15).
6. If the value jumped more than 10 °C since a reading less than 15 min old, takes a second shot after 5 s and stores only if both agree within 3 °C (protects against a hand or shadow over the dial).
7. Stores a `DeviceReading` with `raw_payload = {temperature, angle, contrast}` on the "Boiler Gauge" device (type `gauge_camera`) and runs device alerts.

A skipped reading stores nothing; if readings keep failing, the device goes offline after 40 min like other sensors.

## Where to find what

| What | Where |
|---|---|
| Camera URL, name, thresholds, calibration | `config/services.php` → `gauge_camera` (URL overridable via `GAUGE_CAMERA_URL` in `.env`) |
| Command (capture, sanity checks, store) | `app/Console/Commands/ReadGaugeCamera.php` |
| Needle detection | `app/Services/GaugeReader.php` |
| Schedule (every 3 min) | `routes/console.php` |
| Device type constant | `App\Models\Device::TYPE_GAUGE_CAMERA` |
| Enum migration | `database/migrations/2026_12_06_000001_add_gauge_camera_to_device_type_enum.php` |
| Dashboard card (temp + read confidence, shown first) | `resources/views/livewire/sensor-dashboard.blade.php` (`$isGauge`), ordering in `app/Livewire/SensorDashboard.php` |
| Latest annotated shot (file) | `storage/app/private/gauge/latest.jpg` |
| Latest annotated shot (browser, local network only) | `/gauge/snapshot`, also shown in the card's expand panel |
| Warnings (camera down, low confidence, unconfirmed jump) | `storage/logs/laravel.log` |

The gauge is excluded from the dashboard's "Average" temperature.

## Calibration

Calibration is pixel coordinates in the camera's full-resolution shot (1920×1080): needle pivot `center`, the `0` mark `min_point` and the `120` mark `max_point`. Redo it if the phone or the gauge moves:

1. Open `http://<camera>/shot.jpg` and save it.
2. Read the three points in any image editor and update `config/services.php`.
3. Run `php artisan gauge:read` and check `latest.jpg`: green dots should sit on 0 and 120, the red line on the needle, and the blue rings should stay between the hub and the tick marks (adjust `r_inner` / `r_outer` if not).

## IP Webcam endpoints used

`/enabletorch`, `/disabletorch`, `/focus`, `/nofocus`, `/shot.jpg`
