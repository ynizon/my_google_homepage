<?php

namespace App\Helpers;

use App\Models\User;
use Google\Service\Gmail;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use Google\Auth\OAuth2;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Spatie\GoogleCalendar\Event;

use Illuminate\Support\Facades\Cookie;
use Google_Service_Calendar;
class Helper
{
    public const CLIENT_SECRET = 'app/google-calendar/client_secret.json';
    public function revokeToken($token) {
        try {
            $client = new \Google_Client();
            $client->setAuthConfig(storage_path(self::CLIENT_SECRET));
            $client->revokeToken($token['access_token']);
        } catch(\Exception $e){
            //Nothing
            //echo $e->getMessage();
        }
    }

    public function removeAll($userId) {
        $user = User::find($userId);
        $token = json_decode($user->google_access_token_json, true);

        $this->revokeToken($token);
        $user->provider_name = '';
        $user->remember_token = '';
        $user->google_access_token_json = '';
        $user->save();

        $this->removePictures($userId);
        $cacheFilename = $this->getCacheDirFilename($userId);
        if (file_exists($cacheFilename)) {
            //unlink($cacheFilename);
        }
    }

    public function removePictures($userId){
        $dirPictures = $this->getUserDir($userId);
        /*if (file_exists($dirPictures)) {
            array_map('unlink', glob("$dirPictures/*.*"));
            rmdir($dirPictures);
        }*/
    }

    public const PICTURE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    public function refreshInfos($userId) {
        $cacheFilename = $this->getCacheDirFilename($userId);
        $events = $this->getEvents($userId);

        // Google indisponible : on garde les derniers evenements enregistres, avec le message d'erreur en plus
        $errors = array_filter($events, fn ($e) => !empty($e['error']));
        if (count($errors) > 0 && file_exists($cacheFilename)) {
            $old = json_decode(file_get_contents($cacheFilename), true);
            $lastEvents = array_filter($old['events'] ?? [], fn ($e) => empty($e['error']));
            $events = array_merge(array_values($lastEvents), array_values($errors));
            $this->sortEvents($events);
        }

        $json = ["events" => $events, "albums" => $this->getAlbums($userId), "date" => date("Y-m-d")];
        file_put_contents($cacheFilename, json_encode($json));
    }

    public function countUnreadEmails($userId) {
        $client = $this->getUserClient($userId);
        $service = new Gmail($client);

        try{
            $results = $service->users_messages->listUsersMessages('me', ['labelIds'=>'INBOX','q'=>'is:unread']);
            $nb =  count($results->getMessages());
        }catch(\Exception $e) {
            // TODO(developer) - handle error appropriately
            $nb = $e->getMessage();
        }
        return $nb;
    }

    /**
     * Les albums sont les sous-dossiers du dossier photos de l'utilisateur.
     */
    public function getAlbums($userId) {
        $albums = [];
        foreach (glob($this->getUserDir($userId) . '/*', GLOB_ONLYDIR) as $dir) {
            $albums[basename($dir)] = basename($dir);
        }
        ksort($albums, SORT_NATURAL | SORT_FLAG_CASE);
        return $albums;
    }

    /**
     * Liste les photos du dossier local de l'utilisateur (ou d'un album = sous-dossier),
     * en chemins relatifs a ce dossier.
     */
    public function getPictures($userId, $albumId = null) {
        $baseDir = $this->getUserDir($userId);
        $dir = $baseDir;
        if (!empty($albumId) && $albumId !== '-') {
            $albumDir = $baseDir . '/' . basename($albumId);
            if (is_dir($albumDir)) {
                $dir = $albumDir;
            }
        }

        $pictures = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            // Ignore les fichiers vides laisses par les anciens telechargements Google Photos rates
            if ($file->isFile() && $file->getSize() > 1024
                && in_array(strtolower($file->getExtension()), self::PICTURE_EXTENSIONS)) {
                $pictures[] = str_replace('\\', '/', substr($file->getPathname(), strlen($baseDir) + 1));
            }
        }
        return $pictures;
    }

    public function readInfos($userId) {
        $now = date("Y-m-d");
        $cacheFilename = $this->getCacheDirFilename($userId);
        $json = json_decode(file_get_contents($cacheFilename), true);
        $albums = $json["albums"];
        $eventsTmp = $json["events"];

        $events = [];
        foreach ($eventsTmp as $event) {
            $futur = date('Y-m-d', strtotime($now . ' + 11 days'));

            if ($event['date'] >= date("Y-m-d")) {
                if ($event['date'] <= $futur) {
                    if ($event['date'] == date("Y-m-d")) {
                        $event["css"] .= "color:red;";
                        if ($event['hour'] <= date("H:i")) {
                            $event["css"] .= "text-decoration:line-through;";
                        }
                    }
                    $key = $event["date"]."-".$event["summary"];
                    $events[$key] = $event;
                }
            }
        }

        $user = User::find($userId);
        $pictures = $this->getPictures($userId, $user ? $user->album_id : null);
        $photo = ['filename' => count($pictures) > 0 ? $pictures[array_rand($pictures)] : ''];

        return ["albums" => $albums,"events" => $events,"photo" => $photo];
    }

    public function getTheUser() {
        $authEmail = Cookie::get("auth_email");
        $authPassword = Cookie::get("auth_password");
        return User::where("email",$authEmail)->where("password",$authPassword)->first();
    }

    public function getEvents($userId) {
        //Liste des evenements
        $user = User::find($userId);
        $events = [];
        try {
			$client = $this->getUserClient($userId);
			$calendar = new Google_Service_Calendar($client);
			$calendars = $calendar->calendarList->listCalendarList();
        }catch(\Exception $e){
            // Jeton Google expire / revoque : il faut refaire la connexion Google
            report($e);
            $events[] = ["error"=>true,"frequency"=>"","day"=>"","css"=>"color:red;","date"=>date("Y-m-d"),"hour"=>"23:59",
                "summary"=>"Connexion Google expirée pour ".$user->email." :", "link"=>["url"=>"/goGoogle","label"=>"se reconnecter"]];
            return $events;
        }
        try {
			
			foreach ($calendars as $calendar){
				$eventsTmp = Event::get(null, null, [], $calendar->getId());
				foreach ($eventsTmp as $item) {
					if (!empty($item->__get("summary"))) {
						$reccurence = '';//$item->getRecurrence();
						$hour = '';
						if ($item->getSortDate() !== null) {
							$date = substr($item->getSortDate(), 0, 10);
							$hour = substr($item->getSortDate(), 11, 5);
						} else {
							$date = $item->getSortDate();
						}

						$events[] = ["date" => $date, "hour" => $hour, "frequency" => $reccurence,
							"summary" => $item->__get("summary") . " (".$calendar->getSummary().")", "css" => ""];

						/*
						if (isset($item["recurrence"])) {
							$reccurence = " (RECURRENT)";
							$dateMin = $date;
							$dateRecurence = '';
							if (stripos($item["recurrence"][0], "WEEKLY") !== false) {
								while ($dateMin <= $futur) {
									$dateMin = date('Y-m-d', strtotime($dateMin . ' + 7 days'));
									if ($dateRecurence == '' && $dateMin >= $now) {
										$dateRecurence = $dateMin;
										$date = $dateRecurence;
									}
								}
							}
							if (stripos($item["recurrence"][0], "MONTHLY") !== false) {
								while ($dateMin <= $futur) {
									$dateMin = date('Y-m-d', strtotime($dateMin . ' + 1 month'));
									if ($dateRecurence == '' && $dateMin >= $now) {
										$dateRecurence = $dateMin;
										$date = $dateRecurence;
									}
								}
							}
							if (stripos($item["recurrence"][0], "YEARLY") !== false) {
								while ($dateMin < $futur) {
									$dateMin = date('Y-m-d', strtotime($dateMin . ' + 1 year'));
									if ($dateRecurence == '' && $dateMin >= $now) {
										$dateRecurence = $dateMin;
										$date = $dateRecurence;
									}
								}
							}
						}
						$events[] = $date . $hour . $reccurence . " - " . $item->__get("summary");
						*/

					}
				}

				$eventsTmp = $events;
				$events = [];
				foreach ($eventsTmp as $event) {
					$date = $event["date"];
					$tabDate = explode('-', $date);
					if (count($tabDate) > 2) {
						$timestamp = mktime(0, 0, 0, $tabDate[1], $tabDate[2], $tabDate[0]);
						$jour = date('D', $timestamp);
						switch ($jour) {
							case 'Mon':
								$jour = 'Lundi';
								break;
							case 'Tue':
								$jour = 'Mardi';
								break;
							case 'Wed':
								$jour = 'Mercredi';
								break;
							case 'Thu':
								$jour = 'Jeudi';
								break;
							case 'Fri':
								$jour = 'Vendredi';
								break;
							case 'Sat':
								$jour = 'Samedi';
								break;
							case 'Sun':
								$jour = 'Dimanche';
								break;
						}

						$event["day"] = $jour;

						$events[] = $event;
					}
				}
            }
        }catch(\Exception $e){
            report($e);
            $events[] = ["error"=>true,"frequency"=>"","day"=>"","css"=>"","date"=>date("Y-m-d"),"hour"=>"23:59","summary"=>"Le calendrier de ".$user->email." email n'a pas autorisé l'accès à homepage-v2@chrome-frame-692.iam.gserviceaccount.com"];
        }
		
		
		$this->sortEvents($events);
        return $events;
    }

	public function sortEvents(array &$events) {
        // Utilisation d'une fonction anonyme (Closure)
        usort($events, function($a, $b) {
            // 1. Comparaison par 'date'
            $date_comparison = strcmp($a['date'], $b['date']);
            
            if ($date_comparison !== 0) {
                return $date_comparison;
            }
            
            // 2. Si les dates sont identiques, comparaison par 'hour'
            return strcmp($a['hour'], $b['hour']);
        });
    }

    public function getUserClient($userId){
        $user = User::find($userId);
        if ($user) {
            /**
             * Strip slashes from the access token json
             * if you don't strip mysql's escaping, everything will seem to work
             * but you will not get a new access token from your refresh token
             */
            $accessTokenJson = stripslashes($user->google_access_token_json);

            /**
             * Get client and set access token
             */
            $client = $this->getClient();
            $client->setAccessToken($accessTokenJson);

            /**
             * Handle refresh
             */
            if ($client->isAccessTokenExpired()) {
                if (empty($client->getRefreshToken())) {
                    throw new \RuntimeException("Jeton Google expiré sans refresh_token : reconnexion nécessaire");
                }
                // fetch new access token
                $newToken = $client->fetchAccessTokenWithRefreshToken($client->getRefreshToken());
                if (isset($newToken['error'])) {
                    throw new \RuntimeException("Renouvellement du jeton Google refusé : ".$newToken['error']);
                }
                $client->setAccessToken($client->getAccessToken());

                // save new access token
                $user->google_access_token_json = json_encode($client->getAccessToken());
                $user->save();
            }
            return $client;
        }
    }

    /**
     * Gets a google client
     *
     * @return \Google_Client
     * @throws \Google\Exception
     */
    public function getClient():\Google_Client
    {
        // load our config.json that contains our credentials for accessing google's api as a json string
        $configJson = storage_path(self::CLIENT_SECRET);

        // define an application name
        $applicationName = config("app.url");

        // create the client
        $client = new \Google_Client();
        $client->setApplicationName($applicationName);
        $client->setAuthConfig($configJson);
        $client->setAccessType('offline'); // necessary for getting the refresh token
        $client->setApprovalPrompt('force'); // necessary for getting the refresh token
        // scopes determine what google endpoints we can access. keep it simple for now.
        $client->setScopes(
            [
                \Google\Service\Oauth2::USERINFO_PROFILE,
                \Google\Service\Oauth2::USERINFO_EMAIL,
                \Google\Service\Oauth2::OPENID,
                \Google\Service\Drive::DRIVE_METADATA_READONLY,
                \Google\Service\Oauth2::OPENID,
                \Google\Service\Gmail::GMAIL_READONLY,
                'https://www.googleapis.com/auth/calendar.readonly',
            ]
        );
        $client->setRedirectUri(config("app.url")."/connect.php");
        $client->setIncludeGrantedScopes(true);
        return $client;
    } // getClient

    public function getPicture($filename, $userId) {
        $baseDir = realpath($this->getUserDir($userId));
        $path = empty($filename) ? false : realpath($baseDir . '/' . $filename);
        // Refuse tout chemin qui sortirait du dossier photos de l'utilisateur
        if ($path === false || !is_file($path) || filesize($path) <= 1024
            || !str_starts_with($path, $baseDir . DIRECTORY_SEPARATOR)) {
            $path = base_path('public/screenshot.jpg');
        }
        return response()->file($path);
    }

    public function updateUserToken($userId, $accessToken) {
        $user = User::find($userId);
        if (!isset($accessToken["error"])) {
            // Google ne renvoie pas toujours de refresh_token : on garde l'ancien
            $oldToken = json_decode(stripslashes((string) $user->google_access_token_json), true);
            if (empty($accessToken["refresh_token"]) && !empty($oldToken["refresh_token"])) {
                $accessToken["refresh_token"] = $oldToken["refresh_token"];
            }
            $user->provider_name ='google';
            $user->google_access_token_json = json_encode($accessToken);
            $user->save();
        }
    }

    public function getUserDir($userId) {
        $dirPictures = storage_path("app/pictures");
        if (!file_exists($dirPictures)) {
            mkdir($dirPictures);
        }
        $dirPictures = storage_path("app/pictures/".$this->getCacheFilename($userId));
        if (!file_exists($dirPictures)) {
            mkdir($dirPictures);
        }
        return $dirPictures;
    }

    public function getCacheDirFilename($userId) {
        return storage_path("app")."/".$this->getCacheFilename($userId).".json";
    }

    public function getCacheFilename($userId){
        $user = User::find($userId);
        if ($user) {
            return md5($user->email);
        } else {
            return "cache";
        }
    }
}
