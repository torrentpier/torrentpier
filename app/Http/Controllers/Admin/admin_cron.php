<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

if (!empty($setmodules)) {
    if (IS_SUPER_ADMIN) {
        $module[APP_NAME]['CRON'] = basename(__FILE__) . '?mode=list';
    }

    return;
}

$mode = request()->query->get('mode', '');
$job_id = request()->query->getInt('id');
$submit = request()->isPost() && request()->post->has('submit');
$jobs = request()->post->has('select') ? get_id_csv(array_filter(get_id_ary(request()->getArray('select')), static fn (int $id): bool => $id > 0)) : '';
$cron_action = request()->post->get('cron_action', '');

// Route GETs with no mode (or run without an id) straight to the list. POST
// form submits carry their `mode` in the body, so leave those alone.
if (!$submit && (!$mode || ($mode == 'run' && !$job_id))) {
    redirect('admin/' . basename(__FILE__) . '?mode=list');
}

if (!IS_SUPER_ADMIN) {
    bb_die(__('ONLY_FOR_SUPER_ADMIN'), 403);
}

// State-changing GET actions still need a CSRF token in the URL — admin row
// actions (Run, Delete, Repair) are rendered as `<a>` links in the legacy
// template, so the token rides as ?_token=… instead of a POST body field.
if (in_array($mode, ['run', 'delete', 'repair'], true)
    && !TorrentPier\Http\Csrf::verify(request()->query->get(TorrentPier\Http\Csrf::FIELD))
) {
    bb_die('CSRF token mismatch.', 419);
}

$sql = DB()->fetch_rowset('SELECT * FROM ' . BB_CONFIG . " WHERE config_name = 'cron_check_interval'");

foreach ($sql as $row) {
    $config_name = $row['config_name'];
    $config_value = $row['config_value'];
    $default_config[$config_name] = $config_value;

    $new[$config_name] = request()->post->get($config_name, $default_config[$config_name]);

    if ($submit && $row['config_value'] != $new[$config_name]) {
        bb_update_config([$config_name => $new[$config_name]]);
    }
}

template()->assign_vars([
    'CRON_ENABLED' => TorrentPier\Helpers\CronHelper::isEnabled(),
    'CRON_CHECK_INTERVAL' => htmlCHR((string)$new['cron_check_interval']),
]);

switch ($mode) {
    case 'list':
        $sql = DB()->fetch_rowset('SELECT * FROM ' . BB_CRON . ' ORDER BY cron_id');

        foreach ($sql as $i => $row) {
            $execution_time = $row['execution_time'] ?? 0;

            if ($execution_time > 0) {
                $execution_time_formatted = number_format($execution_time, 4) . ' ' . __('SEC');

                if ($execution_time < 1) {
                    $time_color = '#286e0f';
                } elseif ($execution_time < 10) {
                    $time_color = '#d7b101';
                } else {
                    $time_color = '#bc2a4d';
                }

                $execution_time_formatted = '<span style="color: ' . $time_color . ';"><b>' . $execution_time_formatted . '</b></span>';
            } else {
                $execution_time_formatted = '—';
            }

            template()->assign_block_vars('list', [
                'ROW_CLASS' => !($i % 2) ? 'row2' : 'row1',
                'JOB_ID' => $i + 1,
                'CRON_ID' => $row['cron_id'],
                'CRON_ACTIVE' => $row['cron_active'] ? '<img src="/assets/images/icon_run.gif" alt="' . __('YES') . '" />' : '<img src="/assets/images/icon_delete.gif" alt="' . __('NO') . '" />',
                'CRON_TITLE' => htmlCHR((string)$row['cron_title']),
                'CRON_SCRIPT' => htmlCHR((string)$row['cron_script']),
                'SCHEDULE' => $row['schedule'] ? __('SCHEDULE')[$row['schedule']] : '<b class="leech">' . __('NOSELECT') . '</b>',
                'RUN_DAY' => $row['run_day'],
                'LAST_RUN' => $row['last_run'],
                'NEXT_RUN' => $row['next_run'],
                'RUN_COUNT' => $row['run_counter'],
                'EXECUTION_TIME' => $execution_time_formatted,
            ]);
        }

        template()->assign_vars([
            'TPL_CRON_LIST' => true,
            'S_CRON_ACTION' => 'admin_cron.php',
            'S_MODE' => 'list',
        ]);

        //detect cron status
        if (files()->isFile(CRON_RUNNING)) {
            template()->assign_vars([
                'CRON_RUNNING' => true,
            ]);
        }
        break;

    case 'repair':
        if (files()->isFile(CRON_RUNNING)) {
            files()->move(CRON_RUNNING, CRON_ALLOWED);
        }
        redirect('admin/' . basename(__FILE__) . '?mode=list');
        break;

    case 'run':
        TorrentPier\Legacy\Admin\Cron::run_jobs($job_id);
        redirect('admin/' . basename(__FILE__) . '?mode=list');
        break;

    case 'edit':
        $row = DB()->fetch_row('SELECT * FROM ' . BB_CRON . " WHERE cron_id = {$job_id}");
        if (!$row) {
            bb_die(__('JOB_NOT_FOUND') . '<br /><br />' . sprintf(__('CLICK_RETURN_JOBS'), '<a href="admin_cron.php?mode=list">', '</a>'), 404);
        }

        template()->assign_vars([
            'CRON_ID' => (int)$row['cron_id'],
            'CRON_ACTIVE' => (int)$row['cron_active'],
            'CRON_TITLE' => htmlCHR((string)$row['cron_title']),
            'CRON_SCRIPT' => htmlCHR((string)$row['cron_script']),
            'RUN_DAY' => $row['run_day'],
            'RUN_TIME' => htmlCHR((string)($row['run_time']?->format('%H:%I:%S') ?? '')),
            'RUN_ORDER' => (int)$row['run_order'],
            'LAST_RUN' => htmlCHR((string)$row['last_run']),
            'NEXT_RUN' => htmlCHR((string)$row['next_run']),
            'RUN_INTERVAL' => htmlCHR((string)($row['run_interval']?->format('%H:%I:%S') ?? '')),
            'LOG_ENABLED' => (int)$row['log_enabled'],
            'LOG_FILE' => htmlCHR((string)$row['log_file']),
            'LOG_SQL_QUERIES' => (int)$row['log_sql_queries'],
            'DISABLE_BOARD' => (int)$row['disable_board'],
            'RUN_COUNTER' => (int)$row['run_counter'],
        ]);

        $run_day = [__('DAY') => 0];
        for ($i = 1; $i <= 28; $i++) {
            $run_day[$i] = $i;
        }

        $schedule = [__('SCHEDULE')['select'] => 0];
        foreach (__('SCHEDULE') as $type => $key) {
            $schedule[$key] = $type;
        }

        template()->assign_vars([
            'TPL_CRON_EDIT' => true,
            'S_CRON_ACTION' => 'admin_cron.php',
            'S_MODE' => 'edit',
            'SCHEDULE' => build_select('schedule', $schedule, $row['schedule']),
            'RUN_DAY' => build_select('run_day', $run_day, $row['run_day']),
            'L_CRON_EDIT_HEAD' => __('CRON_EDIT_HEAD_EDIT'),
        ]);
        break;

    case 'add':
        $run_day = [__('DAY') => 0];
        for ($i = 1; $i <= 28; $i++) {
            $run_day[$i] = $i;
        }

        $schedule = [];
        foreach (__('SCHEDULE') as $type => $key) {
            $schedule[$key] = $type;
        }

        template()->assign_vars([
            'TPL_CRON_EDIT' => true,
            'S_CRON_ACTION' => 'admin_cron.php',
            'S_MODE' => 'add',
            'SCHEDULE' => build_select('schedule', $schedule, 'select', null, null),
            'RUN_DAY' => build_select('run_day', $run_day, 0, null, null),
            'CRON_ID' => '',
            'CRON_ACTIVE' => 1,
            'CRON_TITLE' => '',
            'CRON_SCRIPT' => '',
            'RUN_TIME' => '',
            'RUN_ORDER' => 255,
            'LAST_RUN' => '1900-01-01 00:00:00',
            'NEXT_RUN' => '1900-01-01 00:00:00',
            'RUN_INTERVAL' => '',
            'LOG_ENABLED' => 0,
            'LOG_FILE' => '',
            'LOG_SQL_QUERIES' => 0,
            'DISABLE_BOARD' => 0,
            'RUN_COUNTER' => 0,
        ]);
        break;

    case 'delete':
        $removed = TorrentPier\Legacy\Admin\Cron::delete_jobs($job_id);
        $message = $removed > 0 ? __('JOB_REMOVED') : __('JOB_NOT_FOUND');
        bb_die($message . '<br /><br />' . sprintf(__('CLICK_RETURN_JOBS'), '<a href="admin_cron.php?mode=list">', '</a>') . '<br /><br />' . sprintf(__('CLICK_RETURN_ADMIN_INDEX'), '<a href="index.php?pane=right">', '</a>'), $removed > 0 ? 200 : 404);
        break;
}

if ($submit) {
    $mode2 = request()->post->get('mode', '');
    if ($mode2 == 'list') {
        if ($cron_action == 'run' && $jobs) {
            TorrentPier\Legacy\Admin\Cron::run_jobs($jobs);
        } elseif ($cron_action == 'delete' && $jobs) {
            TorrentPier\Legacy\Admin\Cron::delete_jobs($jobs);
        } elseif (($cron_action == 'disable' || $cron_action == 'enable') && $jobs) {
            TorrentPier\Legacy\Admin\Cron::toggle_active($jobs, $cron_action);
        }
        redirect('admin/' . basename(__FILE__) . '?mode=list');
    } elseif (TorrentPier\Legacy\Admin\Cron::validate_cron_post(request()->post->all()) == 1) {
        if ($mode2 == 'edit') {
            TorrentPier\Legacy\Admin\Cron::update_cron_job(request()->post->all());
        } elseif ($mode2 == 'add') {
            TorrentPier\Legacy\Admin\Cron::insert_cron_job(request()->post->all());
        } else {
            bb_die('Invalid mode: ' . htmlCHR((string)$mode2), 400);
        }

        redirect('admin/' . basename(__FILE__) . '?mode=list');
    } else {
        bb_die(TorrentPier\Legacy\Admin\Cron::validate_cron_post(request()->post->all()), 400);
    }
}

print_page('admin_cron.tpl', 'admin');
