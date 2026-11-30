<?php

/**
 * TorrentPier – Bull-powered BitTorrent tracker engine
 *
 * @copyright Copyright (c) 2005-2026 TorrentPier (https://torrentpier.com)
 * @link      https://github.com/torrentpier/torrentpier for the canonical source repository
 * @license   https://github.com/torrentpier/torrentpier/blob/master/LICENSE MIT License
 */

namespace TorrentPier\Legacy\Admin;

/**
 * Class Cron
 * @package TorrentPier\Legacy\Admin
 */
class Cron
{
    /**
     * Run cron jobs
     */
    public static function run_jobs(string $jobs): void
    {
        $jobs = self::sanitize_job_ids($jobs);
        if ($jobs === '') {
            return;
        }

        if (!\defined('IN_CRON')) {
            \define('IN_CRON', true);
        }

        if (!DB()->get_lock('cron', 1)) {
            return;
        }

        try {
            $sql = 'SELECT * FROM ' . BB_CRON . " WHERE cron_id IN ({$jobs})";
            if (!$result = DB()->sql_query($sql)) {
                bb_die('Could not obtain cron script');
            }

            while ($row = DB()->sql_fetchrow($result)) {
                $job = (string)$row['cron_script'];
                $job_id = (int)$row['cron_id'];
                $job_script = self::resolve_cron_script($job);

                if ($job_script === null) {
                    bb_die(\sprintf(__('CRON_SCRIPT_MISSING'), htmlCHR($job)) . '<br /><br />' . \sprintf(__('CLICK_RETURN_JOBS'), '<a href="admin_cron.php?mode=list">', '</a>'));
                }

                $log_file = ($row['log_file']) ?: $job;
                $cron_runtime_log = [];
                $cron_write_log = ($row['log_enabled'] >= 1);

                if ($cron_write_log) {
                    $cron_runtime_log[] = '[MANUAL RUN] Started at ' . date('Y-m-d H:i:s') . ' from admin panel';
                }

                $start_time = microtime(true);
                (static function (string $script): void {
                    require $script;
                })($job_script);
                $execution_time = microtime(true) - $start_time;

                if ($cron_write_log && \is_array($cron_runtime_log) && !empty($cron_runtime_log)) {
                    $cron_runtime_log[] = '[MANUAL RUN] Finished at ' . date('Y-m-d H:i:s');
                    $cron_runtime_log[] = '';
                    bb_log($cron_runtime_log, CRON_LOG_DIR . '/' . basename((string)$log_file));
                }

                DB()->query('
                    UPDATE ' . BB_CRON . ' SET
                        last_run = NOW(),
                        run_counter = run_counter + 1,
                        execution_time = ' . (float)$execution_time . ",
                        next_run =
                    CASE
                        WHEN schedule = 'hourly' THEN
                            DATE_ADD(NOW(), INTERVAL 1 HOUR)
                        WHEN schedule = 'daily' THEN
                            DATE_ADD(DATE_ADD(CURDATE(), INTERVAL 1 DAY), INTERVAL TIME_TO_SEC(COALESCE(run_time, '00:00:00')) SECOND)
                        WHEN schedule = 'weekly' THEN
                            DATE_ADD(
                                DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(NOW()) DAY), INTERVAL 7 DAY),
                            INTERVAL CONCAT(ROUND(COALESCE(run_day, 1) - 1), ' ', COALESCE(run_time, '00:00:00')) DAY_SECOND)
                        WHEN schedule = 'monthly' THEN
                            DATE_ADD(
                                DATE_ADD(DATE_SUB(CURDATE(), INTERVAL DAYOFMONTH(NOW()) - 1 DAY), INTERVAL 1 MONTH),
                            INTERVAL CONCAT(ROUND(COALESCE(run_day, 1) - 1), ' ', COALESCE(run_time, '00:00:00')) DAY_SECOND)
                        ELSE
                            DATE_ADD(NOW(), INTERVAL TIME_TO_SEC(COALESCE(run_interval, '00:00:00')) SECOND)
                    END
                    WHERE cron_id = {$job_id}
                ");
            }
        } finally {
            DB()->release_lock('cron');
        }
    }

    /**
     * Delete cron jobs
     */
    public static function delete_jobs(string $jobs): int
    {
        $jobs = self::sanitize_job_ids($jobs);
        if ($jobs === '') {
            return 0;
        }

        DB()->query('DELETE FROM ' . BB_CRON . " WHERE cron_id IN ({$jobs})");

        return DB()->affected_rows();
    }

    /**
     * Toggle activity of cron jobs
     */
    public static function toggle_active(string $jobs, string $cron_action): void
    {
        $jobs = self::sanitize_job_ids($jobs);
        if ($jobs === '') {
            return;
        }

        $active = ($cron_action == 'disable') ? 0 : 1;
        DB()->query('UPDATE ' . BB_CRON . " SET cron_active = {$active} WHERE cron_id IN ({$jobs})");
    }

    /**
     * Validate cron admin post query
     *
     *
     * @return int|string
     */
    public static function validate_cron_post(array $cron_arr)
    {
        $errors = 'Errors in: ';
        $errnum = 0;
        if (empty($cron_arr['cron_title'])) {
            $errors .= 'cron title (empty value), ';
            $errnum++;
        }
        if (empty($cron_arr['cron_script'])) {
            $errors .= 'cron script (empty value), ';
            $errnum++;
        } elseif (self::resolve_cron_script((string)$cron_arr['cron_script']) === null) {
            $errors .= 'cron script (invalid or missing script), ';
            $errnum++;
        }
        if ($errnum > 0) {
            $result = $errors . ' total ' . $errnum . ' errors <br/> <a href="javascript:history.back(-1)">Back</a>';
        } else {
            $result = 1;
        }

        return $result;
    }

    /**
     * Insert cron job to database
     */
    public static function insert_cron_job(array $cron_arr): void
    {
        $data = self::prepare_cron_data($cron_arr);
        $cronTitle = $data['cron_title'];
        $cronScript = $data['cron_script'];

        $row = DB()->table(BB_CRON)
            ->select('cron_title, cron_script')
            ->where('cron_title = ? OR cron_script = ?', $cronTitle, $cronScript)
            ->fetch();

        if ($row) {
            if ($cronScript == $row['cron_script']) {
                $langmode = __('SCRIPT_DUPLICATE');
            } else {
                $langmode = __('TITLE_DUPLICATE');
            }

            $message = $langmode . '<br /><br />' . \sprintf(__('CLICK_RETURN_JOBS_ADDED'), '<a href="javascript:history.back(-1)">', '</a>') . '<br /><br />' . \sprintf(__('CLICK_RETURN_JOBS'), '<a href="admin_cron.php?mode=list">', '</a>') . '<br /><br />' . \sprintf(__('CLICK_RETURN_ADMIN_INDEX'), '<a href="index.php?pane=right">', '</a>');

            bb_die($message);
        }

        DB()->table(BB_CRON)->insert($data);
    }

    /**
     * Update cron job in database
     */
    public static function update_cron_job(array $cron_arr): void
    {
        $cron_id = (int)($cron_arr['cron_id'] ?? 0);
        if ($cron_id <= 0) {
            bb_die(__('JOB_NOT_FOUND'), 400);
        }

        $data = self::prepare_cron_data($cron_arr);

        DB()->table(BB_CRON)
            ->where('cron_id', $cron_id)
            ->update($data);
    }

    private static function sanitize_job_ids(string $jobs): string
    {
        return get_id_csv(array_filter(get_id_ary($jobs), static fn (int $id): bool => $id > 0));
    }

    private static function resolve_cron_script(string $script): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_.-]+\.php$/', $script) || basename($script) !== $script) {
            return null;
        }

        $baseDir = realpath(CRON_JOB_DIR);
        if ($baseDir === false) {
            return null;
        }

        $resolved = realpath($baseDir . DIRECTORY_SEPARATOR . $script);
        if ($resolved === false || !is_file($resolved) || !str_starts_with($resolved, $baseDir . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $resolved;
    }

    private static function prepare_cron_data(array $cron_arr): array
    {
        $cronScript = (string)($cron_arr['cron_script'] ?? '');
        if (self::resolve_cron_script($cronScript) === null) {
            bb_die(\sprintf(__('CRON_SCRIPT_MISSING'), htmlCHR($cronScript)) . '<br /><br />' . \sprintf(__('CLICK_RETURN_JOBS'), '<a href="admin_cron.php?mode=list">', '</a>'), 400);
        }

        $allowedSchedules = ['hourly', 'daily', 'weekly', 'monthly', 'interval'];
        $schedule = (string)($cron_arr['schedule'] ?? 'daily');
        if (!\in_array($schedule, $allowedSchedules, true)) {
            $schedule = 'daily';
        }

        $rawRunDay = $cron_arr['run_day'] ?? null;
        $runDay = null;
        if ($rawRunDay !== null && $rawRunDay !== '' && (string)$rawRunDay !== '0') {
            $dayInt = (int)$rawRunDay;
            if ($dayInt >= 1 && $dayInt <= 28) {
                $runDay = (string)$dayInt;
            }
        }

        $rawRunTime = isset($cron_arr['run_time']) ? trim((string)$cron_arr['run_time']) : '';
        $runTime = ($rawRunTime === '' || $rawRunTime === '0') ? null : $rawRunTime;

        $rawRunInterval = isset($cron_arr['run_interval']) ? trim((string)$cron_arr['run_interval']) : '';
        $runInterval = ($rawRunInterval === '' || $rawRunInterval === '0') ? null : $rawRunInterval;

        $lastRun = isset($cron_arr['last_run']) && trim((string)$cron_arr['last_run']) !== ''
            ? trim((string)$cron_arr['last_run'])
            : '1900-01-01 00:00:00';

        $nextRun = isset($cron_arr['next_run']) && trim((string)$cron_arr['next_run']) !== ''
            ? trim((string)$cron_arr['next_run'])
            : '1900-01-01 00:00:00';

        return [
            'cron_active' => !empty($cron_arr['cron_active']) ? 1 : 0,
            'cron_title' => (string)($cron_arr['cron_title'] ?? ''),
            'cron_script' => $cronScript,
            'schedule' => $schedule,
            'run_day' => $runDay,
            'run_time' => $runTime,
            'run_order' => max(0, min(255, (int)($cron_arr['run_order'] ?? 0))),
            'last_run' => $lastRun,
            'next_run' => $nextRun,
            'run_interval' => $runInterval,
            'log_enabled' => !empty($cron_arr['log_enabled']) ? 1 : 0,
            'log_file' => (string)($cron_arr['log_file'] ?? ''),
            'log_sql_queries' => !empty($cron_arr['log_sql_queries']) ? 1 : 0,
            'disable_board' => !empty($cron_arr['disable_board']) ? 1 : 0,
            'run_counter' => max(0, (int)($cron_arr['run_counter'] ?? 0)),
        ];
    }
}
