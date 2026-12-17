<?php

namespace App\Http\Controllers;

use App\Models\Alarm;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Spatie\GoogleCalendar\Event;

use Illuminate\Support\Facades\Cookie;
use App\Helpers\Helper;

class ClockController extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    protected Helper $helper;

    public function __construct(Helper $helper){
        $this->helper = $helper;
    }

	public function clock() {
        $radios = Alarm::RADIOS;
        $sounds = [];

        return view("clock", compact("radios", "sounds"));
	}

    /**
     * Relaie le flux d'une radio (les flux http ne passent pas dans une page https).
     * Seules les radios connues sont acceptees : sinon n'importe qui pourrait faire lire
     * au serveur une adresse interne ou un fichier local (file:///data/.env...).
     */
    public function player(Request $request) {
        $url = (string) $request->input('url');
        if (!in_array($url, Alarm::allowedSounds(), true)) {
            abort(404);
        }

        return response()->stream(function () use ($url) {
            set_time_limit(0);
            $context = stream_context_create(['http' => ['method' => 'GET', 'header' => "Accept-language: en\r\n"]]);
            $fpOrigin = @fopen($url, 'rb', false, $context);
            if ($fpOrigin === false) {
                return;
            }
            while (!feof($fpOrigin) && !connection_aborted()) {
                echo fread($fpOrigin, 4096);
                flush();
            }
            fclose($fpOrigin);
        }, 200, ['Content-Type' => 'application/octet-stream']);
    }

    public function alarms(Request $request) {
        $alarms = [];
        if (Auth::user()) {
            $alarms = Auth::user()->alarms;
        }

        return view("clock/alarms",compact("alarms"));
    }

    public function events(Request $request) {
        $radios = Alarm::RADIOS;
        $events = [];
        if (Auth::user()) {
            $eventsTmp = $this->helper->getEvents(Auth::user()->id);
            foreach ($eventsTmp as $event) {
                if ($event['date'] == date("Y-m-d")) {
                    $events[] = $event;
                }
            }
        }

        return view("clock/events",compact("events","radios"));
    }

    public function saveAlarm(Request $request) {
        if (!Auth::user()) {
            abort(403);
        }
        $data = $request->validate([
            'alarm_id' => 'nullable|integer',
            'day' => 'nullable|array',
            'day.*' => 'integer|between:1,7',
            'sound' => ['required', 'string', \Illuminate\Validation\Rule::in(Alarm::allowedSounds())],
            'hour' => 'required|integer|between:0,23',
            'minute' => 'required|integer|between:0,59',
        ]);

        $alarm = new Alarm();
        if (!empty($data['alarm_id'])) {
            $alarm = $this->findUserAlarm($data['alarm_id']) ?? new Alarm();
        }

        for ($nbJour = 1; $nbJour < 8; $nbJour++) {
            $field = "day".$nbJour;
            $alarm->$field = 0;
        }
        foreach ($data['day'] ?? [] as $day) {
            $field = "day" . (int) $day;
            $alarm->$field = 1;
        }

        $alarm->status = $request->has("status") ? 1 : 0;
        $alarm->sound = $data['sound'];
        $alarm->hour = (int) $data['hour'];
        $alarm->minute = (int) $data['minute'];
        $alarm->user_id = Auth::user()->id;
        $alarm->save();
    }

    public function deleteAlarm(Request $request) {
        $alarm = $this->findUserAlarm($request->input("alarm_id"));
        if ($alarm) {
            $alarm->delete();
        }
    }

    public function loadAlarm($id) {
        $alarm = $this->findUserAlarm($id);
        if (!$alarm) {
            abort(404);
        }
        return response()->json([
            'hour' => $alarm->hour,
            'minute' => $alarm->minute,
            'sound' => $alarm->sound,
            'day1' => $alarm->day1,
            'day2' => $alarm->day2,
            'day3' => $alarm->day3,
            'day4' => $alarm->day4,
            'day5' => $alarm->day5,
            'day6' => $alarm->day6,
            'day7' => $alarm->day7,
            'status' => $alarm->status,
            'alarm_id' => $alarm->id,
        ]);
    }

    /**
     * Une alarme de l'utilisateur connecte, ou null (pas connecte, inconnue ou a quelqu'un d'autre).
     */
    private function findUserAlarm($id): ?Alarm {
        if (!Auth::user() || (int) $id <= 0) {
            return null;
        }
        return Alarm::where('id', (int) $id)->where('user_id', Auth::user()->id)->first();
    }
}
