<?php

namespace App\Http\Controllers;

use DateTime;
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

class Controller extends BaseController
{
    use AuthorizesRequests, ValidatesRequests;

    protected Helper $helper;

    public function __construct(Helper $helper){
        $this->helper = $helper;
    }

    public function refresh(Request $request) {
        // Rafraichit les evenements et la liste des albums (sous-dossiers du dossier photos)
        $user = $this->currentUserOrFail();
        $this->helper->refreshInfos($user->id);
        $nbFiles = count($this->helper->getPictures($user->id, $user->album_id));

        return view('refresh', compact('nbFiles'));
    }

    public function refreshEmails() {
        $user = $this->currentUserOrFail();
        $nbEmails = $this->helper->countUnreadEmails($user->id);
        $emailsError = '';
        if (!is_numeric($nbEmails)) {
            $emailsError = $nbEmails;
            $nbEmails = '';
        }
        if ($nbEmails == 0) {
            $nbEmails = '';
        }
        return view('refreshemails', compact('emailsError','nbEmails'));
    }

    public function changeAlbum(Request $request) {
        $user = $this->currentUserOrFail();
        $albumId = $request->input("album_id");
        $user->album_id = (empty($albumId) || $albumId === '-') ? '' : basename($albumId);
        $user->save();

        return redirect("/main");
    }

    public function main(){
        $user = $this->helper->getTheUser();
        if (!$user) {
            return redirect("/login");
        }
        $albumIdSelected = $user->album_id;
        $this->helper->refreshInfos($user->id);
        $infos = $this->helper->readInfos($user->id);

        return view("/welcome",["albums" =>$infos["albums"],"events"=>$infos["events"],"photo"=>$infos["photo"],
            "albumIdSelected"=>$albumIdSelected]);
    }

    public function root(Request $request) {
        $authEmail = Cookie::get("auth_email");
        $authPassword = Cookie::get("auth_password");
        if (empty($authEmail) || empty($authPassword)) {
            return redirect("/login");
        }

        $user = User::where("email",$authEmail)->where("password",$authPassword)->first();
        if ($user) {
            Auth::login($user);
            if (empty($user->provider_name)) {
                return redirect("/dashboard");
            }
            return redirect("/main");
        }
    }

    /**
     * Utilisateur connecte (cookie), sinon 403.
     */
    private function currentUserOrFail(): User {
        $user = $this->helper->getTheUser();
        if (!$user) {
            abort(403);
        }
        return $user;
    }

    public function tos() {
        return view("/tos");
    }

    public function privacy() {
        return view("/privacy");
    }

    public function removeAll() {
        $user = $this->helper->getTheUser();
        if ($user) {
            $this->helper->removeAll($user->id);
        }

        foreach ($_COOKIE as $cookie) {
            Cookie::queue(Cookie::forget($cookie));
        }
        return redirect('login')->with(Auth::logout());
    }

    public function picture(Request $request){
        $user = $this->currentUserOrFail();
        $filename = (string) $request->input("filename");
        return $this->helper->getPicture($filename, $user->id);
    }

    public function connect(Request $request) {
        $user = $this->currentUserOrFail();
        // Le "state" prouve que c'est bien cet utilisateur qui a demande la connexion Google
        // (sinon un tiers pourrait faire rattacher son propre compte Google a cette session)
        $expectedState = $request->session()->pull('google_oauth_state');
        if (empty($expectedState) || !hash_equals($expectedState, (string) $request->input('state'))) {
            abort(403, 'Connexion Google invalide, recommencez.');
        }
        $client = $this->helper->getClient();
        $authCode = $request->input("code");
        if (!empty($authCode)) {
            $accessToken = $client->fetchAccessTokenWithAuthCode($authCode);
            $this->helper->updateUserToken($user->id, $accessToken);
        }

        return redirect("/");
    }

    public function goGoogle(Request $request){
        $user = $this->currentUserOrFail();
        $client = $this->helper->getClient();
        $state = \Illuminate\Support\Str::random(40);
        $request->session()->put('google_oauth_state', $state);
        $client->setState($state);

        /**
         * Generate the url at google we redirect to
         */
        $scopes = [
            \Google\Service\Oauth2::USERINFO_PROFILE,
            \Google\Service\Oauth2::USERINFO_EMAIL,
            \Google\Service\Oauth2::OPENID,
            \Google\Service\Calendar::CALENDAR_READONLY,
            \Google\Service\Gmail::GMAIL_READONLY,
        ];

	$client->setPrompt('consent');
        $authUrl = $client->createAuthUrl($scopes, ['login_hint'=>$user->email]);
        return redirect()->away($authUrl);
    }

    public function dashboard(Request $request) {
        $user = $this->helper->getTheUser();
        $email = $user->email ?? '';
        return view('dashboard', compact('email'));
    }
	
	public function fb(Request $request) {
		$pageevents = json_decode((string) $request->input("events"), true);
		if (!is_array($pageevents)) {
			abort(400);
		}

		$infos = [];
		foreach ($pageevents as $events){
			if (!is_array($events)) {
				continue;
			}
			foreach ($events as $event){
				if (is_array($event) && isset($event['date']) && is_string($event['date'])){
					// Ces donnees viennent d'un formulaire sans jeton CSRF : on n'accepte que des liens
					// et des images en http(s), sinon un "javascript:..." s'executerait sur la page
					$event['url'] = $this->safeUrl($event['url'] ?? '');
					$background = is_array($event['picture'] ?? null) ? ($event['picture']['backgroundImage'] ?? '') : '';
					$event['picture'] = ['backgroundImage' => (is_string($background)
						&& preg_match('#^url\(\s*["\']?https?://[^"\'()\s<>]+["\']?\s*\)$#i', $background)) ? $background : 'none'];
					foreach (['cat', 'title'] as $field) {
						$event[$field] = is_string($event[$field] ?? null) ? $event[$field] : '';
					}
					$event['date2'] = $this->convertirDateFr($event['date']);
					if ($event['date2'] >= date("Y-m-d H")){
						$infos[] = $event;
					}
				}
			}
		}
		
		usort($infos, function($a, $b) {
			return strtotime($a['date2']) <=> strtotime($b['date2']);
		});
        return view('fb', compact('infos'));
    }
	
	private function safeUrl($url): string {
		return (is_string($url) && preg_match('#^https?://#i', $url)) ? $url : '#';
	}

	private function convertirDateFr($dateStr) {
		date_default_timezone_set('Europe/Paris');
		$now = new DateTime();

		$joursAbr = [
			'lun' => 'Mon', 'mar' => 'Tue', 'mer' => 'Wed',
			'jeu' => 'Thu', 'ven' => 'Fri', 'sam' => 'Sat', 'dim' => 'Sun'
		];

		$joursComplet = [
			'lundi' => 'Monday', 'mardi' => 'Tuesday', 'mercredi' => 'Wednesday',
			'jeudi' => 'Thursday', 'vendredi' => 'Friday',
			'samedi' => 'Saturday', 'dimanche' => 'Sunday'
		];

		$moisAbr = [
			'janv' => 'Jan', 'févr' => 'Feb', 'fevr' => 'Feb',
			'mars' => 'Mar', 'mar' => 'Mar',
			'avr' => 'Apr',
			'mai' => 'May',
			'juin' => 'Jun',
			'juil' => 'Jul',
			'août' => 'Aug', 'aout' => 'Aug',
			'sept' => 'Sep',
			'oct' => 'Oct',
			'nov' => 'Nov',
			'déc' => 'Dec', 'dec' => 'Dec',
			'février' => 'Feb', 'avril' => 'Apr', 'août' => 'Aug', 'septembre' => 'Sep',
			'octobre' => 'Oct', 'novembre' => 'Nov', 'décembre' => 'Dec'
		];

		$original = $dateStr;

		// 🔹 Nettoyage
		$dateStr = strtolower($dateStr);
		$dateStr = str_replace(['à', ','], '', $dateStr);
		$dateStr = preg_replace('/\s+/', ' ', trim($dateStr));

		// 🔹 Traduction jour abrégé
		foreach ($joursAbr as $fr => $en) {
			$dateStr = preg_replace('/\b' . preg_quote($fr, '/') . '\b\.?/', $en, $dateStr);
		}

		// 🔹 Traduction mois
		foreach ($moisAbr as $fr => $en) {
			$dateStr = preg_replace('/\b' . preg_quote($fr, '/') . '\b\.?/', $en, $dateStr);
		}

		// 🔹 Cas particuliers : Aujourd'hui
		if (stripos($dateStr, 'aujourd') !== false) {
			preg_match('/(\d{1,2}:\d{2})/', $dateStr, $match);
			$time = $match[1] ?? '00:00';
			return $now->format('Y-m-d') . " $time:00";
		}

		// 🔹 Cas particuliers : Demain
		if (stripos($dateStr, 'demain') !== false) {
			preg_match('/(\d{1,2}:\d{2})/', $dateStr, $match);
			$time = $match[1] ?? '00:00';
			$tomorrow = (clone $now)->modify('+1 day');
			return $tomorrow->format('Y-m-d') . " $time:00";
		}

		// 🔹 Cas particuliers : Ce jeudi / Ce samedi ...
		if (preg_match('/ce\s+(\w+)/i', $original, $match)) {
			$jourFr = strtolower($match[1]);
			$englishDay = $joursComplet[$jourFr] ?? null;
			if ($englishDay) {
				$targetDate = (clone $now)->modify("next $englishDay");

				// Si on est le jour même, on reste sur aujourd'hui
				if (strtolower($now->format('l')) === strtolower($englishDay)) {
					$targetDate = $now;
				}

				preg_match('/(\d{1,2}:\d{2})/', $dateStr, $timeMatch);
				$time = $timeMatch[1] ?? '00:00';

				return $targetDate->format('Y-m-d') . " $time:00";
			}
		}

		// 🔹 Ajouter année si absente
		if (!preg_match('/\b\d{4}\b/', $dateStr)) {
			$dateStr .= ' ' . $now->format('Y');
		}

		// 🔹 Formats typiques français traduits
		$formats = [
			'D d M H:i Y',
			'D d M Y H:i',
			'D j M Y H:i',
			'd M Y H:i',
			'd M Y',
		];

		foreach ($formats as $format) {
			$dt = DateTime::createFromFormat($format, $dateStr);
			if ($dt && empty(DateTime::getLastErrors()['error_count'])) {
				return $dt->format('Y-m-d H:i:s');
			}
		}

		// 🔹 Dernier recours
		$timestamp = strtotime($dateStr);
		if ($timestamp !== false) {
			return date('Y-m-d H:i:s', $timestamp);
		}

		return null;
	}
}
