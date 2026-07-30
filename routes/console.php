<?php

use Illuminate\Support\Facades\Schedule;

/**
 * Incremental indexing keeps the index current; this nightly full rebuild is
 * the safety net that repairs anything a lost job left stale.
 */
Schedule::command('search:index')->dailyAt('02:00');
