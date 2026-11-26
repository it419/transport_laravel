<?php

namespace App\Http\Controllers\Gps;

use App\Livewire\Gps\Live;
use App\Services\Gps\GpsDevices;
use App\Services\Gps\GpsHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * A vehicle's route as KML for Google Earth / My Maps (CI3 Livemap::download_history_kml, same layers and styles): a
 * Route folder (line of at most 2000 fixes, start, end), a Points folder (at most 1990, coloured by speed) and Events.
 * Every text is XML-escaped with control characters removed.
 */
class HistoryKml
{
    public function __invoke(Request $request, GpsDevices $devices, GpsHistory $history, int $device)
    {
        Gate::authorize('menu', 'history');
        $row = Live::find($devices, $device) ?? abort(404);
        $q = fn (string $key, string $default = '') => is_string($request->query($key)) ? $request->query($key) : $default;
        [$from, $fromTime, $to, $toTime] = [$q('from'), $q('from_time', '00:00'), $q('to'), $q('to_time', '23:59')];
        try {
            [$start, $end] = GpsHistory::range($from, $fromTime, $to, $toTime);
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }
        $fromTime = substr($start, 11, 5);
        $toTime = substr($end, 11, 5);
        $h = $history->load($device, $start, $end);

        $x = fn ($s) => htmlspecialchars((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', (string) $s), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $when = fn (string $t) => str_replace(' ', 'T', $t).'+05:30'; // the GPS database stores IST
        $vehicle = $row['vehicle']['rc_number'] ?? ($row['rc_from_name'] ?: $row['name']);
        $summary = '<b>Vehicle:</b> '.$x($vehicle).'<br><b>From:</b> '.$x($h['first']['time'] ?? $start).'<br><b>To:</b> '.$x($h['last']['time'] ?? $end)
            .'<br><b>Points:</b> '.$h['total'].'<br><b>Distance:</b> '.$h['distance_km'].' km<br><b>Avg speed:</b> '.$h['avg_speed_kmh'].' km/h<br><b>Max speed:</b> '.$h['max_speed_kmh'].' km/h';
        $cdata = fn (string $html) => '<![CDATA['.str_replace(']]>', ']]]]><![CDATA[>', $html).']]>';

        $k = ['<?xml version="1.0" encoding="UTF-8"?>', '<kml xmlns="http://www.opengis.net/kml/2.2">', '<Document>',
            '<name>'.$x($vehicle.' | '.$start.' to '.$end).'</name>', '<description>'.$cdata($summary).'</description>',
            '<Style id="route"><LineStyle><color>fff6823b</color><width>4</width></LineStyle></Style>',
            '<Style id="start"><IconStyle><Icon><href>http://maps.google.com/mapfiles/kml/paddle/grn-circle.png</href></Icon></IconStyle></Style>',
            '<Style id="end"><IconStyle><Icon><href>http://maps.google.com/mapfiles/kml/paddle/red-circle.png</href></Icon></IconStyle></Style>',
            '<Style id="event"><IconStyle><Icon><href>http://maps.google.com/mapfiles/kml/paddle/ylw-stars.png</href></Icon></IconStyle></Style>'];
        // Points by speed (KML colour aabbggrr): stopped grey, <=20 green, <=40 yellow, <=60 orange, >60 red.
        foreach (['s0' => 'ff9e9e9e', 's1' => 'ff00c853', 's2' => 'ff00d7ff', 's3' => 'ff0080ff', 's4' => 'ff0000ff'] as $id => $colour) {
            $k[] = '<Style id="'.$id.'"><IconStyle><color>'.$colour.'</color><scale>0.5</scale><Icon><href>http://maps.google.com/mapfiles/kml/shapes/shaded_dot.png</href></Icon></IconStyle><LabelStyle><scale>0</scale></LabelStyle></Style>';
        }

        if ($h['first']) {
            $marker = fn (string $name, string $style, array $p) => '<Placemark><name>'.$x($name).'</name><TimeStamp><when>'.$x($when($p['time'])).'</when></TimeStamp><styleUrl>#'.$style.'</styleUrl>'
                .'<description>'.$cdata('<b>Time:</b> '.$x($p['time']).'<br><b>Speed:</b> '.$p['speed'].' km/h<br><b>Address:</b> '.$x($p['address'] ?: 'NA')).'</description>'
                .'<Point><coordinates>'.$p['lng'].','.$p['lat'].',0</coordinates></Point></Placemark>';
            $coords = implode(' ', array_map(fn (array $p) => round($p['lng'], 6).','.round($p['lat'], 6), $h['kml_line']));
            $k[] = '<Folder><name>Route</name>';
            $k[] = '<Placemark><name>'.$x($vehicle.' route').'</name><description>'.$cdata($summary).'</description><styleUrl>#route</styleUrl><LineString><tessellate>1</tessellate><coordinates>'.$coords.'</coordinates></LineString></Placemark>';
            $k[] = $marker('Start '.substr($h['first']['time'], 11, 5), 'start', $h['first']);
            $k[] = $marker('End '.substr($h['last']['time'], 11, 5), 'end', $h['last']);
            $k[] = '</Folder>';

            $shown = count($h['kml_points']);
            $k[] = '<Folder><name>'.($shown < $h['total'] ? 'Points (speed &amp; time, '.$shown.' of '.$h['total'].')' : 'Points (speed &amp; time)').'</name>';
            foreach ($h['kml_points'] as $p) {
                $s = $p['speed'];
                $style = $s < 1 ? 's0' : ($s <= 20 ? 's1' : ($s <= 40 ? 's2' : ($s <= 60 ? 's3' : 's4')));
                $k[] = '<Placemark><name>'.$x(substr($p['time'], 11).' - '.$s.' km/h').'</name><TimeStamp><when>'.$x($when($p['time'])).'</when></TimeStamp><styleUrl>#'.$style.'</styleUrl>'
                    .'<ExtendedData><Data name="Time"><value>'.$x($p['time']).'</value></Data><Data name="Speed (km/h)"><value>'.$s.'</value></Data>'
                    .'<Data name="Course"><value>'.$p['course'].'</value></Data><Data name="Address"><value>'.$x($p['address'] ?: 'NA').'</value></Data></ExtendedData>'
                    .'<Point><coordinates>'.$p['lng'].','.$p['lat'].',0</coordinates></Point></Placemark>';
            }
            $k[] = '</Folder>';
        }

        $k[] = '<Folder><name>Events</name>';
        foreach (array_slice($h['events'], 0, 1990) as $e) {
            if ($e['lat'] === null || $e['lng'] === null) {
                continue;
            }
            $k[] = '<Placemark><name>'.$x($e['label'].' '.substr($e['time'], 11, 5)).'</name><TimeStamp><when>'.$x($when($e['time'])).'</when></TimeStamp><styleUrl>#event</styleUrl>'
                .'<description>'.$cdata('<b>Event:</b> '.$x($e['label']).'<br><b>Time:</b> '.$x($e['time']).'<br><b>Address:</b> '.$x($e['address'] ?: 'NA')).'</description>'
                .'<Point><coordinates>'.$e['lng'].','.$e['lat'].',0</coordinates></Point></Placemark>';
        }
        $k[] = '</Folder>';
        $k[] = '</Document>';
        $k[] = '</kml>';

        $name = preg_replace('/[^A-Za-z0-9_-]+/', '_', $vehicle.'_'.$from.'_'.str_replace(':', '', $fromTime).'_to_'.$to.'_'.str_replace(':', '', $toTime)).'.kml';

        return response(implode("\n", $k), 200, [
            'Content-Type' => 'application/vnd.google-earth.kml+xml; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
