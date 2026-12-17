## My Homepage

My homepage is a web application to give you a default homepage on your browser with the list of your events,
and a new pictures of your family each time you refresh.

## Installation
- rename .env.example to .env 
- composer install
- create a database/database.sqlite empty file
- php artisan migrate

On your google cloud platform, create a new application and enable the Calendar and Gmail APIs.
Go your authentification, then store credentials here:
- storage/app/google-calendar/client_secret.json (Google sign-in: calendars list, Gmail counter)
- storage/app/google-calendar/service-account-credentials.json (for events)

- Add it on your browser with this extension:
  Fast New Tab Redirect for chrome - https://chrome.google.com/webstore/detail/fast-new-tab-redirect/ohnfdmfkceojnmepofncbddpdicdjcoi

## Custom

You can change shortcuts in the header in resources/views/favorites.php

## Informations

Pictures are read from `storage/app/pictures/<md5 of your email>/` (jpg, jpeg, png, gif, webp).
Each sub-folder is an album you can choose on the page. Google Photos is not used any more:
since March 2025 Google only lets an application read the pictures it uploaded itself.
To import an album: on photos.google.com, open it, menu ⋮ > "Download all", then unzip it into a sub-folder.

Offline: the browser keeps a copy of the last page (menu, events, picture) and shows it when the site is unavailable
(service worker `public/sw.js`, HTTPS only).

Events API can have a service account, so you need to add the client_email of your service account file on your calendar.
Gmail readonly is require to get a counter of unread email.

## Docker
Image: `ynizon/homepage` (built and pushed by the GitHub workflow on every push to `master`, and every day to pick up PHP security fixes).

The application is in the image; a single folder keeps your data:
````
docker run -d --name homepage -p 8052:80 -v /path/on/your/host/homepage-data:/data ynizon/homepage
````

`/data` holds:
- `.env`: your settings (`APP_URL`...), created from `.env.example` on the first start
- `database.sqlite`: users, alarms and Google tokens
- `storage/`: pictures (`storage/app/pictures/<md5 of your email>/`), Google keys (`storage/app/google-calendar/`), cache of the events, logs, sessions

The container runs nginx (static files served directly) with PHP-FPM and OPcache.

The files of `/data` belong to `www-data` (PHP) and to the group `PGID` (default `100`, "everyone" on QNAP),
which can write them: you can edit them from the NAS. Set `-e PGID=...` for another group.

At startup, the container creates what is missing in `/data`, runs the migrations, caches the settings, routes and views
(restart it after changing `/data/.env`), then starts PHP-FPM and nginx.

After the first start, set your variables in `/data/.env`, copy your Google keys and your pictures, and restart the container.
`APP_URL` must be the public HTTPS address: Google sends you back to `APP_URL/connect.php` after sign-in
(add it to the authorized redirect URIs of your OAuth client).

The image has the Watchtower label `com.centurylinklabs.watchtower.enable=true`: Watchtower redeploys the container when a new image is published.
To update by hand: pull the new image and recreate the container with the same `/data` folder:
````
docker pull ynizon/homepage
docker rm -f homepage
docker run -d --name homepage -p 8052:80 -v /path/on/your/host/homepage-data:/data ynizon/homepage
````

## Screenshot
<img src="/public/screenshot.png">
