<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

use TorrentPier\Http\Controllers\RobotsController;
use TorrentPier\Router\LegacyAdapter;
use TorrentPier\Router\Router;
use TorrentPier\Router\SemanticUrl\LegacyRedirect;
use TorrentPier\Router\SemanticUrl\RouteAdapter;

/**
 * Route definitions for TorrentPier web application
 *
 * @param Router $router
 */
return function (Router $router): void {
    $basePath = dirname(__DIR__);

    // Middleware aliases (resolved from HttpKernel)
    $auth = $router->resolveMiddleware('auth');

    $router->get('/robots.txt', new RobotsController);

    $router->group('', function ($group) use ($basePath, $auth) {
        $group->any('/threads/{params}[/]', new RouteAdapter('threads'));

        $group->any('/forums/{params}[/]', new RouteAdapter('forums'));

        $group->any('/groups[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/group.php', 'group'))
            ->middleware($auth);
        $group->any('/groups/{params}/edit[/]', new RouteAdapter('groups_edit'))
            ->middleware($auth);
        $group->any('/groups/{params}[/]', new RouteAdapter('groups'))
            ->middleware($auth);

        $group->any('/categories/{params}[/]', new RouteAdapter('categories'));

        $group->any('/profile/bonus[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/profile.php', 'profile', options: ['mode' => 'bonus']))
            ->middleware($auth);
        $group->any('/profile/watchlist[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/profile.php', 'profile', options: ['mode' => 'watch']))
            ->middleware($auth);
        $group->any('/profile/two-step[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/profile.php', 'profile', options: ['mode' => 'two-step']))
            ->middleware($auth);

        $group->any('/members[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/memberlist.php'))
            ->middleware($auth);
        $group->any('/members/{params}/email[/]', new RouteAdapter('members', options: ['action' => 'email']))
            ->middleware($auth);
        $group->any('/members/{params}[/]', new RouteAdapter('members'))
            ->middleware($auth);

        $group->any('/register[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/profile.php', 'profile', options: ['mode' => 'register']));
        $group->any('/settings[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/profile.php', 'profile', options: ['mode' => 'editprofile']))
            ->middleware($auth);
        $group->any('/password-recovery[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/profile.php', 'profile', options: ['mode' => 'sendpassword']));
        $group->any('/activate/{u}/{key}[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/profile.php', 'profile', options: ['mode' => 'activate']));

        $group->any('/', new LegacyAdapter($basePath . '/app/Http/Controllers/index.php'));
        $group->get('/map[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/index.php', options: ['map' => 1]));

        $group->get('/dl/{t}[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/dl.php'));
        $group->get('/dl/{t}/files[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/filelist.php'));
        $group->any('/dl/{t}/list[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/dl_list.php'));

        $group->get('/feed/{type}/{id}[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/feed.php'))
            ->middleware($auth);

        $group->get('/playback/{t}[/]', new LegacyAdapter($basePath . '/app/Http/Controllers/playback_m3u.php'))
            ->middleware($auth);

        $group->get('/info', new LegacyAdapter($basePath . '/app/Http/Controllers/info.php'));
        $group->get('/terms', new LegacyAdapter($basePath . '/app/Http/Controllers/terms.php'));

        $group->post('/poll', new LegacyAdapter($basePath . '/app/Http/Controllers/poll.php', 'vote'))
            ->middleware($auth);

        $group->any('/login', new LegacyAdapter($basePath . '/app/Http/Controllers/login.php'));
        $group->any('/modcp', new LegacyAdapter($basePath . '/app/Http/Controllers/modcp.php'))
            ->middleware($auth);
        $group->any('/posting', new LegacyAdapter($basePath . '/app/Http/Controllers/posting.php'));
        $group->any('/privmsg', new LegacyAdapter($basePath . '/app/Http/Controllers/privmsg.php', 'pm'))
            ->middleware($auth);
        $group->any('/search', new LegacyAdapter($basePath . '/app/Http/Controllers/search.php'))
            ->middleware($auth);
        $group->any('/tracker', new LegacyAdapter($basePath . '/app/Http/Controllers/tracker.php'))
            ->middleware($auth);

        $group->any('/viewtopic', new LegacyRedirect(
            'threads',
            $basePath . '/app/Http/Controllers/viewtopic.php',
        ));

        $group->any('/viewforum', new LegacyRedirect(
            'forums',
            $basePath . '/app/Http/Controllers/viewforum.php',
        ));
    })->middleware('session')->middleware('csrf');
};
