<?php
/*
 * cqpweb-add-on-suite: has CQPweb choose its preferred collations again, and finds the corpora whose
 * word frequency tables were built with another collation than the one their case and accent settings
 * now call for, or (on unfixed CQPweb 3.3.20, where setting them up failed) were never built; with
 * --fix-corpora, stores the right collation in their settings (CQPweb 3.3.20) and rebuilds or builds
 * their frequency tables, as changing a corpus's case setting or setting up its frequency lists does.
 * VERSION 1.2.0
 *
 * CQPweb stores its preferred collations when it is set up. On the revisions where this package fixes
 * how CQPweb chooses a collation (on MariaDB 10.10 and later it chose a Croatian one), the stored choice
 * stays the unfixed one until it is made again, and the corpora set up before keep tables in that
 * collation. The installer runs this tool without --fix-corpora, which changes no corpus.
 *
 * Output: one "preferred collations:" line, then one line per corpus whose collation is not the one it
 * should be ("CORPUS name: table collation X, should be Y"), and, with --fix-corpora, a "FIXED" line
 * for each one rebuilt. Exit code 0 unless CQPweb reported an error.
 *
 * Usage, on the server, as the web server's user (www-data on Debian and Ubuntu, apache on Fedora):
 *   sudo -u www-data php /var/www/html/cqpweb/lib/cqpweb-add-on-suite/tools-refresh-collations.php
 *   sudo -u www-data php /var/www/html/cqpweb/lib/cqpweb-add-on-suite/tools-refresh-collations.php --fix-corpora
 */
if ('cli' != PHP_SAPI)
	exit("This tool runs only from the command line.\n");
$fix = in_array('--fix-corpora', $argv ?? [], true);

/* CQPweb's own command-line scripts run from its bin/ folder and load its files by relative paths */
chdir(__DIR__ . '/../../bin');
require('../lib/environment.php');
require('../lib/cqp.inc.php');
require('../lib/exiterror-lib.php');
require('../lib/freqtable-lib.php');
require('../lib/html-lib.php');
require('../lib/sql-lib.php');
require('../lib/general-lib.php');
require('../lib/query-lib.php');
require('../lib/annotation-lib.php');
require('../lib/corpus-lib.php');
require('../lib/metadata-lib.php');
require('../lib/useracct-lib.php');
require('../lib/xml-lib.php');

cqpweb_startup_environment($fix ? CQPWEB_STARTUP_ENFORCE_CLI : CQPWEB_STARTUP_DONT_CONNECT_CQP|CQPWEB_STARTUP_ENFORCE_CLI, RUN_LOCATION_ADM);

register_all_best_sql_collations();
$chosen = [];
foreach (['as_cs', 'as_ci', 'ai_cs', 'ai_ci'] as $key)
	$chosen[] = "$key " . get_sql_value("select `value` from `system_info` where `setting_name` = 'best_collate_$key'");
echo 'preferred collations: ', implode(', ', $chosen), "\n";

/* MariaDB 10.10+ names a column's collation in full (utf8mb4_uca1400_ai_ci); CQPweb uses the short name */
$has_full = sql_has_results("select 1 from information_schema.columns where table_schema = 'information_schema'
		and table_name = 'COLLATION_CHARACTER_SET_APPLICABILITY' and column_name = 'FULL_COLLATION_NAME'");
$short = function (?string $c) use ($has_full) : ?string
{
	if (empty($c) || !$has_full)
		return $c;
	$o = get_sql_object("select COLLATION_NAME from information_schema.COLLATION_CHARACTER_SET_APPLICABILITY
			where FULL_COLLATION_NAME = '" . escape_sql($c) . "'");
	return $o ? $o->COLLATION_NAME : $c;
};
$has_word_collate = sql_has_results("show columns from `corpus_info` like 'word_collate'");

foreach (list_sql_values("select id from corpus_info order by id") as $id)
{
	$c = get_sql_object("select * from corpus_info where id = $id");
	$should = get_best_sql_collation((bool)$c->case_sensitive, (bool)$c->accent_sensitive);
	$table = TABLE_BASENAME_FREQTABLE_CORPUS . '_' . int_to_base_36($id) . '_' . int_to_base_36(0, 2);
	$o = get_sql_object("select COLLATION_NAME from information_schema.columns where table_schema = database()
			and table_name = '$table' and column_name = 'item'");
	$built = $o ? $short($o->COLLATION_NAME) : null;
	$stored = $has_word_collate ? $short($c->word_collate) : null;
	$tables_wrong = (null !== $built && $built !== $should);
	/* a corpus with texts but no frequency tables: their setup failed (unfixed 3.3.20 had no collation for it) */
	$tables_missing = (null === $built && 0 < (int)$c->size_texts);
	$setting_wrong = ($has_word_collate && $stored !== $should);
	if (!$tables_wrong && !$tables_missing && !$setting_wrong)
		continue;
	echo "CORPUS {$c->corpus}: ", ($tables_wrong ? "table collation $built" : ($tables_missing ? 'no frequency tables' : 'tables fine')),
		($has_word_collate ? ", stored collation " . ($c->word_collate ?: 'none') : ''), ", should be $should\n";
	if (!$fix)
		continue;
	if ($setting_wrong)
		update_corpus_word_collate((int)$id);
	if ($tables_wrong)
	{
		uncache_freqtables_by_corpus((int)$id);
		make_freqtables_for_corpus($c->corpus);
		update_corpus_sttr((int)$id);
	}
	if ($tables_missing)
	{
		flush_corpus_info_caches();
		setup_all_corpus_freqlist_data($c->corpus);
		update_corpus_sttr((int)$id);
	}
	echo "FIXED {$c->corpus}\n";
}

cqpweb_shutdown_environment();
