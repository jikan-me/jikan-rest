[![Jikan](https://i.imgur.com/ccx3pxo.png)](#jikan-rest-api-v4---unofficial-myanimelistnet-rest-api)

# Jikan REST API v4 - Unofficial MyAnimeList.net REST API
[![Average time to resolve an issue](http://isitmaintained.com/badge/resolution/jikan-me/jikan-rest.svg)](http://isitmaintained.com/project/jikan-me/jikan-rest "Average time to resolve an issue") [![Percentage of issues still open](http://isitmaintained.com/badge/open/jikan-me/jikan-rest.svg)](http://isitmaintained.com/project/jikan-me/jikan-rest "Percentage of issues still open") [![PHP](https://img.shields.io/badge/PHP-^8.4.4-blue.svg?style=flat)]() [![Laravel](https://img.shields.io/badge/Laravel-13-red.svg?style=flat)]() [![Discord Server](https://img.shields.io/discord/460491088004907029.svg?style=flat&logo=discord)](http://discord.jikan.moe)

Jikan is a REST API for [MyAnimeList.net](https://myanimelist.net). It scrapes the website to satisfy the need for API functionality that MyAnimeList.net lacks.

The raison d'être of Jikan is to assist developers easily get the data they need for their apps and projects without having to depend on unstable APIs, or sidetracking their projects to develop parsers.

The word _Jikan_ literally translates to _Time_ in Japanese (**時間**). And that's what this API saves you of. ;)

**Notice**: Jikan REST API does not support authenticated requests. You can not update your lists. Use the official MyAnimeList API for this!


## Installation

### NOTICE: v3
This is Jikan REST API **v4** - which has been merged into master branch. If you're looking for deploying a v3 build, view the v3 branch for installation instructions:
https://github.com/jikan-me/jikan-rest/tree/v3

⚠ v3 is discontinued and will no longer receive any updates.

**For agents & AI:** start at [`AGENTS.md`](AGENTS.md) (agent quickstart), [`llms.txt`](llms.txt) /
`GET /llms.txt` (LLM index), [`docs/INDEX.md`](docs/INDEX.md) (question → file), the OpenAPI spec at
`GET /v4/docs/openapi`, and the function-calling manifest at `GET /v4/ai/manifest.json`.

### Self-hosting

This repository is the self-hostable Jikan REST API: you run your own instance of the
`/v4` API against MyAnimeList. Current release: **4.3.0**.

**Stack:** Laravel 13 · PHP 8.4 · MongoDB (`mongodb/laravel-mongodb` v5) · Octane (Swoole default / FrankenPHP opt-in) · PHPUnit 12 · Laravel Scout search · parser [jikan-me/jikan](https://github.com/jikan-me/jikan) v5.

**Requirements**

- PHP **8.4.4 or newer** with `ext-mongodb` ≥ 2.5, `ext-pcntl` and `ext-swoole` (Composer 2); `ext-brotli` optional
- MongoDB server 8.0 (the Docker stack and CI use `mongo:8.0`; on Linux kernel 6.19+ see [TROUBLESHOOTING](docs/TROUBLESHOOTING.md))
- Optional: Redis (shared cache across containers), Typesense 27 (search; off by default, Mongo `$text` is the fallback)

**Quick start: Docker** (see [docs/DOCKER.md](docs/DOCKER.md))

```bash
docker compose up -d --build                 # app + MongoDB + Redis + Typesense
docker compose exec app php artisan migrate  # one-time: create the MongoDB indexes
curl http://localhost:8080/up                # 200 OK
```

Set `APP_URL` to the public URL of your instance and `APP_KEY` to a stable key in production.

**Quick start: bare metal** (see [docs/SETUP.md](docs/SETUP.md); `./install.sh` automates these steps)

```bash
composer install
cp .env.dist .env && php artisan key:generate   # then set APP_URL and the DB_* values
php artisan migrate
pecl install swoole                             # Octane server extension (once)
php artisan octane:start --server=swoole --port=8000
```

A fresh instance has an empty database; entries are fetched from MyAnimeList on first request.
To pre-populate (search, top, seasons), run the indexers, see [COMMANDS.MD](COMMANDS.MD) and
[docs/POST_FULL_INDEX.md](docs/POST_FULL_INDEX.md). Services and options: [docs/PROVIDERS.md](docs/PROVIDERS.md).

For any additional help, join our [Discord server](http://discord.jikan.moe/).

### Upgrading from 4.2.x

4.3.0 keeps the same `/v4` API but runs on a new platform (Laravel 13 instead of Lumen 9).
Read [docs/UPGRADING.md](docs/UPGRADING.md) before upgrading a 4.2.x instance.

## Public REST API
If you don't want to host your instance, there's a public API available.

- *[Apps/Projects using the REST API](https://jikan.moe/showcase)*

### Documentation
Please view the [documentation](https://docs.api.jikan.moe/).
For any additional help, join our [Discord server](http://discord.jikan.moe/).

## Wrappers

| Language   | Wrappers |
|------------|----------|
| JavaScript | [JikanJS](https://github.com/zuritor/jikanjs) by Zuritor<br>🆕 **(v4)** [JikanJS](https://github.com/mateoaranda/jikanjs) by Mateo Aranda |
| Java       | [Jikan4java](https://github.com/Doomsdayrs/Jikan4java) by Doomsdayrs<br>🆕 **(v4)** [reactive-jikan](https://github.com/SandroHc/reactive-jikan) by Sandro Marques<br>🆕 **(v4)** [Jaikan](https://github.com/ShindouMihou/Jaikan) by ShindouMihou |
| Python     | **(v4)** [JikanPy](https://github.com/abhinavk99/jikanpy) by Abhinav Kasamsetty<br>🆕 **(v4)** [jikan4snek](https://github.com/ScathachGrip/jikan4snek) by Indrawan I. |
| Node.js    | [jikan-node](https://github.com/xy137/jikan-node) by xy137<br>[jikan-nodejs](https://github.com/ribeirogab/jikan-nodejs) by ribeirogab<br>🆕 **(v4)** [Jikan4JS](https://github.com/rizzzigit/jikan4.js) by RizzziGit<br>🆕 **(v4)** [jikan-api.js](https://github.com/OpenianDevelopment/jikan-api.js) by OpenianDev |
| TypeScript | [jikants](https://github.com/Julien-Broyard/jikants) by Julien Broyard<br>[jikan-client](https://github.com/javi11/jikan-client) by Javier Blanco<br>🆕 **(v4)** [jikan-ts](https://github.com/tutkli/jikan-ts) by Clara Castillo<br>🆕 **(v4)** [jikan-api-lightweight-client](https://github.com/HRAshton/jikan-api-lightweight-client) by HRAshton |
| PHP        | [jikan-php](https://github.com/janvernieuwe/jikan-jikanPHP) by Jan Vernieuwe |
| .NET       | 🆕 **(v4)** [Jikan.net](https://github.com/Ervie/jikan.net) by Ervie |
| Go         | 🆕 **(v4)** [jikan-go](https://github.com/darenliang/jikan-go) by Daren Liang<br>[jikan2go](https://github.com/nokusukun/jikan2go) by nokusukun |
| Ruby       | [Jikan.rb](https://github.com/Zerocchi/jikan.rb) by Zerocchi |
| Dart       | [jikan-dart](https://github.com/charafau/jikan-dart) by Rafal Wachol |
| Kotlin     | [JikanKt](https://github.com/GSculerlor/JikanKt) by Ganedra Afrasya |
| Clojure    | 🆕 **(v4)** [jikan-clj](https://github.com/AdaiasMagdiel/jikan-clj) by Adaías Magdiel |

[Add your wrapper here](https://github.com/jikan-me/jikan-rest/edit/master/README.MD)

## Running Tests

```bash
composer phpunit                       # = php vendor/bin/phpunit --no-coverage
```

The suite needs a running MongoDB (it uses the `DB_*` settings; point `DB_DATABASE` at a
database you do not mind being dropped). Run it with `--no-coverage` unless you have a coverage
driver installed.

Note: Some tests hit MyAnimeList and may be affected by their rate limit (HTTP 429).

Contributions are welcome: see [CONTRIBUTING.md](CONTRIBUTING.md) (checks, commit style, PR
expectations). Report security issues privately as described in [SECURITY.md](SECURITY.md).

---
## Backers

A huge thank you to all our Patrons! 🙏 This project wouldn't be running without your support.

We have a free [REST API service](https://jikan.moe), if you wish to support us you can [become a Patron!](https://patreon.com/jikan)

### Sugoi (すごい) Patrons

- [Jared Allard (jaredallard)](https://github.com/jaredallard)
- [hugonun (hug_onun)](https://twitter.com/hug_onun)

### Patrons

- Aaron Treinish
- Abdelhafid Achtaou
- Aika Fujiwara
- Bobby Williams
- Cesar Irad Mendoza
- CrafterSama
- Fro116
- Jason Weatherly
- Jesse
- Kundan Chintamaneni
- Kururin
- Purplepinapples
- Ryo Ando
- Sakamotodesu
- TeraNovaLP

## Development

|||
|------------|----------|
| ![JetBrain](https://user-images.githubusercontent.com/9166451/126047249-9e5bdc63-ae91-4082-bca5-ffe271b421da.png) | Jikan's development is powered by [JetBrain's Open Source License](https://jb.gg/OpenSource) |

A shoutout to their amazing products and for supporting Jikan since early versions!

---

# DISCLAIMER

- Jikan is not affiliated with MyAnimeList.net
- You are responsible for the usage of this API. Please be respectful towards MyAnimeList's [Terms Of Service](https://myanimelist.net/about/terms_of_use)
