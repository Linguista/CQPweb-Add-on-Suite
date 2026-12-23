<?php
/*
 * CQPweb: a user-friendly interface to the IMS Corpus Query Processor
 * Copyright (C) 2008-today Andrew Hardie and contributors
 *
 * See http://cwb.sourceforge.net/cqpweb.php
 *
 * This file is part of CQPweb.
 * 
 * CQPweb is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 * 
 * CQPweb is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 * 
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */




/**
 * @file
 * 
 * This script updates the structure of the database to match the version of the code.
 * 
 * It is theoretically always safe to run this script because, if the db structure is up to date, it won't do anything.
 * 
 * Note that, up to and including 3.0.16, it was assumed that DB changes would be done manually. 
 * 
 * So, all manual changes up to 3.0.16 MUST be applied before running this script.
 */


require('../lib/environment.php');

/* include function library files */
require('../lib/general-lib.php');
require('../lib/html-lib.php');
require('../lib/sql-lib.php');
require('../lib/sql-definitions.php');
require('../lib/useracct-lib.php');
require('../lib/exiterror-lib.php');

require('../bin/cli-lib.php');

/** @var array $argv */
$argv = $argv ?? [];


/* ============================================================
 * VARS THAT NEED UPDATING EVERY TIME A NEW VERSION IS PILED ON 
 */

		/* the most recent database version: ie the last version whose release involved a DB change */
		$last_changed_version = '3.3.20';
		/* LCV "a.b.c" implies that we are up to date after we run upgrade_a_b_{c-1}(); */

		/* 
		 * versions where there is no change. Array of old_version => version that followed. 
		 * E.g. if there were no changes between 3.1.0 and 3.1.1, this array should contain
		 * '3.1.0' => '3.1.1', so that it will NOT look for upgrade_3_1_0(), but (next time
		 * round) it WILL look for upgrade_3_1_1().
		 */
		$versions_where_there_was_no_change = array(
			'3.1.0'  => '3.1.1',
			'3.1.1'  => '3.1.2',
			'3.1.2'  => '3.1.3',
			'3.1.5'  => '3.1.6',
			'3.1.6'  => '3.1.7',
			'3.1.10' => '3.1.11',
			'3.1.11' => '3.1.12',
			'3.1.12' => '3.1.13',
			'3.1.13' => '3.1.14',
			'3.1.14' => '3.1.15',
			'3.1.15' => '3.1.16',
			'3.2.0'  => '3.2.1',
			'3.2.2'  => '3.2.3',
			'3.2.8'  => '3.2.9',
			'3.2.10' => '3.2.12',
			'3.2.13' => '3.2.14',
			'3.2.15' => '3.2.17',
			'3.2.18' => '3.2.19',
			'3.2.20' => '3.2.21',
			'3.2.22' => '3.2.23',
			'3.2.25' => '3.2.26',
			'3.2.27' => '3.2.31',
			'3.2.32' => '3.2.34',
			'3.2.37' => '3.2.39',
			'3.3.1'  => '3.3.2',
			'3.3.10' => '3.3.11',
			'3.3.12' => '3.3.14',
			'3.3.15' => '3.3.18',
);

/* END COMPULSORY UPDATE VARS
 * ==========================
 */



/* ============ * 
 * begin script * 
 * ============ */

/* variable declaration: create slots for included config file to fill. */
$sql_schema = $sql_password = $sql_user = $sql_host = $sql_utf8_set_required = NULL;
$mysql_schema = $mysql_webpass = $mysql_webuser = $mysql_server = $mysql_utf8_set_required = NULL;

/* a hack to make debug printing & sql connection work */
if (file_exists('../lib/config.php'))  /* this will get the config file regardless of whether we are pre- or post- 3.3 */
	require('../lib/config.php');
else
	require('../lib/config.inc.php');

$Config = new NotAFullConfig();

$Config->rehearse = in_array('--rehearse', $argv); 
	/* rehearse = don't actually change anything; rehearse implies stepwise. */ 
$Config->stepwise = $Config->rehearse || in_array('--stepwise', $argv); 
	/* only do ONE step at a time. rehearse imples stepwise. */ 

$Config->debug_on                = false;
$Config->client_is_disconnected  = false;
$Config->debug_html              = false;
$Config->backtrace_on            = false;
$Config->backtrace_for_all       = false;
$Config->Api                     = false;

$Config->sql_utf8_set_required   = $sql_utf8_set_required ?? ($mysql_utf8_set_required ?? false);
$Config->sql_schema   = $sql_schema   ?? $mysql_schema  ;
$Config->sql_password = $sql_password ?? $mysql_webpass ;
$Config->sql_user     = $sql_user     ?? $mysql_webuser ;
$Config->sql_host     = $sql_host     ?? $mysql_server  ;

/* instead of cqpweb_startup_environment( ... ); ....... */
$Config->sql_link = create_sql_link();



/* begin by checking for a really old database version ... */

$result = do_sql_query('show tables like "system_info"');
/* if this table is NOT present, then we have a very old database. 
 * the creation of system_info is the cutoff for "extremely old", 
 * because we can't track versions without it. */

if (0 == $result->num_rows)
{
	echo "Database version is now at < 3.1.0. Database will now be upgraded to 3.1.0...\n";
	upgrade_db_version_from('3.0.16');
}

/* we can now allow automatic tracking of what version we're on */
while (0 > version_compare($version = get_cqpweb_db_version(), $last_changed_version))
{
	echo "Current DB version is $version ; target version is $last_changed_version .  About to upgrade....\n";
	upgrade_db_version_from($version);
}

echo "CQPweb database is now at or above the most-recently-changed version ($last_changed_version). Upgrade complete!\n";



$Config->sql_link->close();

exit(0);





/* --------------------------------------------------------------------------------------------------------- */





function upgrade_db_version_from($oldv)
{
	global $versions_where_there_was_no_change;
	
	if (isset($versions_where_there_was_no_change[$oldv]))
		upgrade_db_version_note($versions_where_there_was_no_change[$oldv]);
	else
	{
		$func = 'upgrade_' . str_replace('.','_',$oldv);
		$func();
	}
}


function upgrade_db_version_note($newv)
{
	do_sql_query("update system_info set value = '$newv' where setting_name = 'db_version'");
	do_sql_query("update system_info set value = '" .  @date(CQPWEB_UI_DATE_FORMAT) . "' where setting_name = 'db_updated'");
}



function rehearse_or_do_upgrade_statements($sql, $target_version)
{
	global $Config;
	
	if (!$Config->rehearse)
	{
		foreach ($sql as $q)
		{
			if (preg_match('/^php /', $q))  /* somewhat of a nasty hack */
				exec($q);
			else
			{
				if (false === do_sql_query($q, false))
					echo "UPGRADE STATEMENT NOT SUCCESSFUL: $q\n";
			}
		}
		upgrade_db_version_note($target_version);
	}
	else
	{
		/* this is our rehearsal code */
		foreach ($sql as $q)
			echo (preg_match('/^php /', $q) ? "\t\t# ----> EXTERNAL SCRIPT CALL:   $q\n" : "\t\t$q ;\n");
		
		echo "CQPweb v $target_version upgrade rehearsal complete.\n\n";
	}
	
	if ($Config->stepwise)
		exit(0);
}



function upgrade_db_longchange_pause()
{
	echo "
		================================================================================
		The next upgrade step can take a long time to run. You should ideally put CQPweb
		into switched-off mode before you continue, if you have not done so already.
		================================================================================\n"
		;
	get_enter_to_continue();
}



/* --------------------------------------------------------------------------------------------------------- */


/*


CREATE TABLE `jobqueue_worker_info` (
`worker_pid`                 int unsigned NOT NULL,
`active_job_id`              int unsigned default NULL,
`n_jobs_done`                smallint unsigned NOT NULL default 0,
primary key (`worker_pid`)
) ENGINE=InnoDB 

 * 
 */



/* 3.3.19->3.3.20 */
function upgrade_3_3_19()
{
	/* this upgrade is a flailing attempt to fix the present mess of collate management. */
	/* cqpweb-add-on-suite fix: CQPweb sent a stray "<<<END_SQL" and read the collation from a table name that does not exist */
	do_sql_query("alter table `corpus_info`
				add column `word_collate` varchar(64) CHARSET ascii COLLATE ascii_bin default NULL
			after `case_sensitive`");
	/* populate the column retroactively; the code to do this should not be needed except for right now. */ 
	foreach(list_sql_values("select id from corpus_info") as $c_id)
	{
		/* the word component of the corpus frequency table (component 00), if this corpus has one */
		$freqlist_tbl = TABLE_BASENAME_FREQTABLE_CORPUS . '_' . int_to_base_36($c_id) . '_' . int_to_base_36(0, 2);
		$word_collate = null;
		if (sql_has_results("show tables like '" . str_replace('_', '\\_', $freqlist_tbl) . "'"))
			$word_collate = get_sql_object("show full columns from `$freqlist_tbl` where Field = 'item'")->Collation ?? null;
		/* no frequency table yet: use the collation that the corpus's case and accent settings call for */
		if (empty($word_collate))
		{
			$c = get_sql_object("select case_sensitive, accent_sensitive from corpus_info where id = $c_id");
			$word_collate = get_best_sql_collation((bool)$c->case_sensitive, (bool)$c->accent_sensitive);
		}
		/* cqpweb-add-on-suite fix: MariaDB 10.10+ reports a column's collation by its full name (utf8mb4_uca1400_ai_ci),
		 * while CQPweb chooses collations by their short name (uca1400_ai_ci); store the short name, as for new corpora */
		if (sql_has_results("select 1 from information_schema.columns where table_schema = 'information_schema'
				and table_name = 'COLLATION_CHARACTER_SET_APPLICABILITY' and column_name = 'FULL_COLLATION_NAME'"))
			if ($short = get_sql_object("select COLLATION_NAME from information_schema.COLLATION_CHARACTER_SET_APPLICABILITY
					where FULL_COLLATION_NAME = '" . escape_sql($word_collate) . "'"))
				$word_collate = $short->COLLATION_NAME;
		/* store that to corpus_info */ 
		do_sql_query("update `corpus_info` set `word_collate` = '$word_collate' where id = $c_id");
	}
	
	upgrade_db_version_note('3.3.20');
}


/* 3.3.18->3.3.19 */
function upgrade_3_3_18()
{
	do_sql_query("alter table user_render_cache add column `context_highlight_adjacent` tinyint(1) NOT NULL default 0");
	upgrade_db_version_note('3.3.19');
}

/* 3.3.14->3.3.15 */
function upgrade_3_3_14()
{
	do_sql_query("alter table user_installer_processes change column `corpus_id` `corpus_id` int unsigned default NULL");
	upgrade_db_version_note('3.3.15');
}

/* 3.3.11->3.3.12 */
function upgrade_3_3_11()
{
	$collate = deduce_best_sql_bin_collation();
	
	do_sql_query('drop table if exists `system_htmlcache`');
	
	do_sql_query(<<<END_SQL
		CREATE TABLE `system_htmlcache` (
			`id`                        bigint unsigned not null auto_increment,
			`type`                      tinyint unsigned not null default 0,
			`param_hash`                char(32) collate ascii_bin,
			`cache_time`                int unsigned not null default 0,
			`data`                      text collate $collate,
			key(`param_hash`),
			primary key(`id`)
		) ENGINE=InnoDB 
	END_SQL
	);
	
	upgrade_db_version_note('3.3.12');
}


/* 3.3.9->3.3.10 */
function upgrade_3_3_9()
{
	$sql = [
			'alter table `saved_queries`      change column `saved` `save_status` tinyint(2) unsigned NOT NULL default 0',
			'alter table `user_cookie_tokens` drop key `token`, add key `token_user_id` (`token`, `user_id`)',
			'alter table `annotation_info`    add column `corpus_id` int unsigned NOT NULL after `corpus`',
			'update      `annotation_info`    set corpus_id = (select id from corpus_info where corpus_info.corpus = annotation_info.corpus)',
 			'alter table `annotation_info`    drop key `corpus`, drop column `corpus`',
			'alter table `annotation_info`    add unique key `corpus_id_handle` (`corpus_id`, `handle`)',
	];
	
	foreach($sql as $s)
		do_sql_query($s);
	
	upgrade_db_version_note('3.3.10');
}

/* 3.3.8->3.3.9 */
function upgrade_3_3_8()
{
	/* goal of this upgrade - add n_ids in various tables that handle subcorpus composition. First, idlink_values */
	

	/* before we start: get a by-corpus map of xml datatypes (needed to update values in saved_subcorpora once we're done. */
	$all_xml_dts = [];

	foreach(list_sql_values("select corpus from corpus_info") as $c)
		$all_xml_dts[$c] = list_sql_values_as_map("select handle, datatype from xml_info where corpus='$c'", 'handle', 'datatype');


	do_sql_query('alter table `idlink_values` add column `n_ids` int unsigned NOT NULL DEFAULT 0 after `description`');
	do_sql_query('update `idlink_values` set `n_ids` = `n_items`');
	do_sql_query('update `idlink_values` set `n_items` = DEFAULT');
	
	/* we now have an n_ids column with the *correct* values, and n_items now has *no* values. */
	
	
	/* update idlink_values.n_items to correct values */
	
	$item_updates = [];
	
	$result_i = do_sql_query('select * from xml_info where datatype = 4');
	
	while ($x = mysqli_fetch_object($result_i))
	{
		$tbl = '_idmd_' . int_to_base_36($x->id);
		
		$result_j = do_sql_query("select * from idlink_fields where xml_id = {$x->id} and datatype = 1");
		
		while ($f = mysqli_fetch_object($result_j))
			foreach(list_sql_values_as_map("select `$f->handle` as cat_handle, sum(n_items) as n_items from `$tbl` group by `$f->handle`", 'cat_handle', 'n_items') as $c_h => $n)
				$item_updates[] = "update idlink_values set n_items = $n where field_id = {$f->id} and handle = '$c_h'";
	}
	
	do_sql_transaction($item_updates);
	
	/* ONWARDS to saved_restrictions. */

	/* note, we can't get the n_ids from the cpos data (which has been decomposed). 
	 * we therefore must uncache, UNLESS the sigil is "@^" because that indicates that n_ids should be 0 anyway. 
	 * so delete where the lead 2 bytes are not "@^". */
	do_sql_query('delete from `saved_restrictions` where substring(serialised_restriction, 1, 2) != "@^"');
	do_sql_query('alter table `saved_restrictions` add column `n_ids` int unsigned NOT NULL DEFAULT 0 after `size_bytes`');
	
	
	/* ONWARDS to saved_subcorpora. */
	
	do_sql_query('alter table `saved_subcorpora` add column `n_ids` int unsigned NOT NULL DEFAULT 0 after `content`');
	
	/* providing correct data is rather trickier here. */
	$sc_updates = [];
	
	
	/* first, let's deal with text lists. They are easy: n of ids = n of texts = n of items. */
	$sc_updates[] = 'update `saved_subcorpora` set n_ids = n_items where content like "^text^id^%"';
	/* likewise, conditions that are just on text: n of ids = n of texts = n of items. */
	$sc_updates[] = 'update `saved_subcorpora` set n_ids = n_items where content like "$^--text|%"';
	
	$result = do_sql_query('select 
								saved_subcorpora.id as id, 
								corpus_info.corpus as corpus, 
								n_items, 
								n_tokens, 
								substring(content, 1, 2) as incipit, 
								content 
							from saved_subcorpora left join corpus_info on corpus_id = corpus_info.id 
							order by saved_subcorpora.id asc');

	while ($o = mysqli_fetch_object($result))
	{
		$m = null;
		
		switch($o->incipit)
		{
		case '$^':
			/* 
			 * conditions on single xml family (incl --text)
			 */
			/* if it's --text: dealt with above. */
			if ('$^--text|' == substr($o->content,0,9))
				/* do nothing. Covered above. */
				break;
			
			/* if here: must be a single xml-family.  */

			
			/* IF there is only one thing being interrogated (ie thing after | or .) (conditions only on one field): 
			 *           IF that condition is an idlink type, e.g. $^u|who/gender~F or $^u|who/agerange~19_29.who/gender~M
			 *                   n_items is correct, but we need n_ids. 
			 *           ELSE, e.g. $^u|trans~overlap
			 *                   n_items is correct, and n_ids should be 0. So nothing to do. 
			 * ELSE, e.g. $^u|trans~overlap.who/gender~M
			 *           n_ids is correctly 0, and n_items is what it should be. So nothing to do. 
			 */
			$fields_in_conds = []; 
			
			list($xfam,$cond_string) = explode('|', substr($o->content, 2));
			$cond_array = explode('.', $cond_string);
			foreach($cond_array as $cond)
			{
				if (false !== strpos($cond, '/'))
					list($fld) = explode('/', $cond);
				else
					list($fld) = explode('~', $cond);
				$fields_in_conds[] = $xfam . '_' . $fld;
			}
			
			$fields_in_conds = array_unique($fields_in_conds);
			
			if (1 == count($fields_in_conds))
			{
				/* only one thing being interrogated; is it an idlink? */
				if (4 != $all_xml_dts[$o->corpus][$fields_in_conds[0]])
					/* not an idlink: so do nothing as per above */
					break;
				/* otherwise, carry on */
			}
			else
				/* multiple things being interrogated. So nothing to do as per above. */
				break;
			
			/* if here: we need to calculate the n ids and insert it. 
			 * to do that, get an sql query on the idlink table.*/
			$x_info = get_sql_object("select * from xml_info where corpus = '$o->corpus' and handle = '{$fields_in_conds[0]}' ");
			$tbl = '_idmd_' .  int_to_base_36($x_info->id);
			
			$col_crits = [];
			foreach($cond_array as $cond)
			{
				list(, $colval)  = explode('/', $cond);
				list($col, $val) = explode('~', $colval);
				if (!isset($col_crits[$col]))
					$col_crits[$col] = [];
				$col_crits[$col][] = $val;
			}
			
			$col_in_stmts = [];
			foreach($col_crits as $col => $val_list)
				$col_in_stmts[] = " (`$col` in ('" . implode("','" , $val_list) . "') ) "; 
			
			$sql_conds = implode(' AND ', $col_in_stmts);
			
			$new_n_ids = get_sql_value("select count(*) from `$tbl` where $sql_conds");
			if (empty($new_n_ids))
				$new_n_ids = 0;
			
			$sc_updates[] = "update saved_subcorpora set n_ids = $new_n_ids where id = {$o->id} ";
			
			/* phew! dunnit! */
			
			break;
			
		case '@^':
			/*
			 * conditions on more than one xml family; n_ids should be 0. So we're fine.
			 */ 
			break;
			
		default:
			/* ought to be ^ then a \w */
			if (!preg_match('/^\^\w/', $o->incipit))
			{
				echo "Error: Unhandled subcorpus incipit!\n";
				var_dump($o);
				break;
			}

			/* this is a list. */
			
			/* is it a list of texts? if so will begin in ^text^id^ */
			if ('^text^id^' == substr($o->content,0,9))
				/* do nothing. Covered above. */
				break;
			
			/* If a list of IDs, then length of list currently stored in n items, but should be in n_ids. And a new n_items is needed.
			   If a list of items, then length of list is correctly stored in n items, and that's as should be */
			if (preg_match('/^\^(\w+)\^(\w*)\^(.*?)$/', $o->content, $m))
			{
				list(, $type, $idfier, $list) = $m;
				if ('' == $idfier)
				{
					/* There is no item identifier. This is a list of sequence-numbers.
					   This length is correctly stored in n items, and n ids is correctly its default ie 0 */
					break;
				}
				else
				{
					/* there is an identifier. Length of list is the n of ids, currently in n items, but shouldn't be. */
					$x_info = get_sql_object("select * from xml_info where corpus = '$o->corpus' and handle = '{$type}_{$idfier}' ");
					
					/* 4 == METADATA_TYPE_IDLINK */
					if (4 != $x_info->datatype)
					{
						echo "Error: Subcorpus $o->id :: has item-identifier but is not of datatype IDLINK or UNIQUIE_ID !\n";
						var_dump($o);
						break;
					}
					
					/* work out the idlink table: as follows. Then get a sum of the n items for those IDs */
					$tbl = '_idmd_' .  int_to_base_36($x_info->id);
					$ids = explode(' ' , $list);
					$new_n_ids = count($ids); /* which should be in n_items already, but might as well count it here */
					$arr = "'" . implode("','", $ids) . "'";
					$new_n_items = get_sql_value("select sum(n_items) from `$tbl` where `__ID` in ($arr)");
					
					$sc_updates[] = "update saved_subcorpora set n_ids = $new_n_ids, n_items = $new_n_items where id = {$o->id}";
				}
			}
			else
			{
				echo "Error: Unhandled subcorpus incipit!\n";
				var_dump($o);
				break;
			}
		
		}
	}

	do_sql_transaction($sc_updates);
	
	/* ============================================== */
	
	upgrade_db_version_note('3.3.9');
}

/* 3.3.7 -> 3.3.8 */
function upgrade_3_3_7()
{
	/* all that we do here is cache the string length of the restriction cache data */
	$sql = [
			'alter table `saved_restrictions` add column `size_bytes` bigint unsigned NOT NULL default 0 after `serialised_restriction`',
			'alter table `saved_restrictions` add key(`cache_time`)',
			'update `saved_restrictions` set `size_bytes` = LENGTH(data)'
	];
	foreach($sql as $s)
		do_sql_query($s);
	
	upgrade_db_version_note('3.3.8');
}

/* 3.3.6->3.3.7 */
function upgrade_3_3_6()
{
	/*
	 * CHANGING SOME FOREIGN KEYS TO INTEGERS
	 * ======================================
	 */
	
	$corpus_id_to_handle_map = list_sql_values_as_map('select id, corpus from corpus_info', 'id', 'corpus');
	
	
	/* SAVED_SUBCORPORA */
	
	if (1 == mysqli_num_rows(do_sql_query('show keys from saved_subcorpora')))
		do_sql_query('alter table `saved_subcorpora` add key corpus_user_id(`corpus_id`, `user_id`)');


	/* SAVED_QUERIES */
	
	do_sql_query('alter table `saved_queries` add column `corpus_id` int unsigned NOT NULL after `user_id`');
	
	$sql_update = [];
	foreach($corpus_id_to_handle_map as $id => $handle)
		$sql_update[] = "update `saved_queries` set `corpus_id` = $id where `corpus` = '$handle'";
	do_sql_transaction($sql_update);
	
	do_sql_query('alter table `saved_queries` 
					drop column `corpus`, 
					add key `corpus_user_id`(`corpus_id`, `user_id`)');
	
	
	/* IDLINK_FIELDS */
	
	do_sql_query('alter table `idlink_fields` 
					drop primary key, 
					add column `id`     int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST, 
					add column `xml_id` int unsigned NOT NULL after `id`');
	
	$sql_update = [];
	$result = do_sql_query("select id, corpus, handle from xml_info");
	while ($o = mysqli_fetch_object($result))
		$sql_update[] = "update `idlink_fields` set `xml_id` = $o->id where att_handle = '$o->handle' and corpus = '$o->corpus'";
	do_sql_transaction($sql_update);
	
	do_sql_query('alter table `idlink_fields` 
					drop column `corpus`,
					drop column `att_handle`,
					add unique key `xml_id_handle`(`xml_id`, `handle`)');
	
	
	/* IDLINK_VALUES */
	
	do_sql_query('alter table `idlink_values` 
					drop primary key, 
					add column `id`       int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST, 
					add column `field_id` int unsigned NOT NULL after `id`');
	
	$sql_update = [];
	$result = do_sql_query("select id, corpus, handle from xml_info");
	while ($o = mysqli_fetch_object($result))
	{
		$inner = do_sql_query("select id, handle from idlink_fields where xml_id = $o->id");
		while ($r = mysqli_fetch_assoc($inner))
			$sql_update[] = "update idlink_values set field_id = {$r['id']} where corpus = '{$o->corpus}' and att_handle = '{$o->handle}' and field_handle = '{$r['handle']}'";
	}
	upgrade_db_version_note('3.3.7');
	do_sql_transaction($sql_update);
	
	do_sql_query('alter table `idlink_values` 
					change column `category_n_items`  `n_items`     int unsigned NOT NULL default 0, 
					change column `category_n_tokens` `n_tokens` bigint unsigned NOT NULL default 0,
					drop column `corpus`,
					drop column `att_handle`,
					drop column `field_handle`,
					add unique key `field_id_handle`(`field_id`, `handle`)');
	
	
	/* TEXT_METADATA_FIELDS */
	
	do_sql_query('alter table `text_metadata_fields` 
					drop primary key,
					add column `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST,
					add column `corpus_id` int unsigned NOT NULL after `corpus`');
		
	$sql_update = [];
	foreach($corpus_id_to_handle_map as $id => $handle)
		$sql_update[] = "update `text_metadata_fields` set `corpus_id` = $id where corpus = '$handle'";
	do_sql_transaction($sql_update);
	
	do_sql_query('alter table `text_metadata_fields` drop column `corpus`, add unique key `corpus_id_handle` (`corpus_id`, `handle`) ');
	
	
	/* TEXT_METADATA_VALUES */
	
	do_sql_query('alter table `text_metadata_values`
					drop primary key,
					add column `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST,
					add column `field_id` int unsigned NOT NULL after `handle`');
	
	$sql_update = [];
	$result = do_sql_query("select 
					`text_metadata_fields`.`id` as field_id, 
					`corpus_info`.`corpus` as corpus, 
					`text_metadata_fields`.`handle` as field_handle 

					from `text_metadata_fields` 
					left join `corpus_info` 
					on corpus_id = corpus_info.id
					");
	while ($o = mysqli_fetch_object($result))
		$sql_update[] = "update text_metadata_values set field_id = $o->field_id where corpus = '$o->corpus' and field_handle = '$o->field_handle'";
	do_sql_transaction($sql_update);
	
	do_sql_query('alter table `text_metadata_values` drop column `corpus`, drop column `field_handle`, add unique key `field_id_handle`(`field_id`, `handle`)');
	
	
	/*
	 * Now, let's fix the suffixes found in the extra css/js fields, 
	 */

	do_sql_query("update `corpus_info` set 
					visualise_conc_extra_js     = REPLACE(visualise_conc_extra_js    , '.js' , ''),
					visualise_conc_extra_css    = REPLACE(visualise_conc_extra_css   , '.css', ''),
					visualise_context_extra_js  = REPLACE(visualise_context_extra_js , '.js' , ''),
					visualise_context_extra_css = REPLACE(visualise_context_extra_css, '.css', '')   ");
	
	
	
	/* Two extra fields for annotation info */
	do_sql_query('alter table `annotation_info`
		add column `viz_data_in_conc`           tinyint(1) NOT NULL default 0 after `is_feature_set`,
		add column `viz_data_in_context`        tinyint(1) NOT NULL default 0 after `viz_data_in_conc`');
	
	
	/* fix names in xml_metadata_values */
	do_sql_query('rename table `xml_metadata_values` to `xml_values`');
	do_sql_query('alter table xml_values change column `category_num_words`    `n_tokens` bigint unsigned NOT NULL DEFAULT 0');
	do_sql_query('alter table xml_values change column `category_num_segments` `n_items`     int unsigned NOT NULL DEFAULT 0');

	
	
	/* ============================================== */
	
	upgrade_db_version_note('3.3.7');
}

/* 3.3.5->3.3.6 */
function upgrade_3_3_5()
{
	do_sql_query('alter table `user_info` add column `catquery_autosave` tinyint(1) NOT NULL default 1 AFTER `thin_default_reproducible`');
	
	upgrade_db_version_note('3.3.6');
}

/* 3.3.4->3.3.5 */
function upgrade_3_3_4()
{
	do_sql_query('alter table `user_info` add column `key_statistic` tinyint(2) unsigned NOT NULL default 0 after `coll_to`');
	do_sql_transaction(['update `user_info` set `key_statistic` = 3']); /* LR with LL was default before this was configurable. */
	
	upgrade_db_version_note('3.3.5');
}


/* 3.3.3->3.3.4 */
function upgrade_3_3_3()
{
	/* foreign keys in saved_subcorpora */
	do_sql_query('alter table `saved_subcorpora` 
						drop key `corpus`, 
						add column `corpus_id` int unsigned NOT NULL after `corpus`,
						add column `user_id` int unsigned NOT NULL after `user`');
	$sql = [];
	
	/* fill new columns using transaction. */
	foreach(list_sql_values_as_map("select `corpus`, `id` from corpus_info", 'corpus', 'id') as $handle => $id)
		$sql[] = "update `saved_subcorpora` set `corpus_id` = $id where `corpus` = '$handle'";
	foreach(list_sql_values_as_map("select `username`, `id` from user_info", 'username', 'id') as $user => $id)
		$sql[] = "update `saved_subcorpora` set `user_id` = $id where `user` = '$user'";
	
	do_sql_transaction($sql);
	
	do_sql_query("alter table `saved_subcorpora` drop column `corpus`, drop column `user`");
	
	
	/* foreign keys in saved_freqtables */
	do_sql_query('alter table `saved_freqtables` 
						add column `corpus_id` int unsigned NOT NULL after `corpus`,
						add column `user_id` int unsigned NOT NULL after `user`');
	$sql = [];
	
	foreach(list_sql_values_as_map("select `corpus`, `id` from corpus_info", 'corpus', 'id') as $handle => $id)
		$sql[] = "update `saved_freqtables` set `corpus_id` = $id where `corpus` = '$handle'";
	foreach(list_sql_values_as_map("select `username`, `id` from user_info", 'username', 'id') as $user => $id)
		$sql[] = "update `saved_freqtables` set `user_id` = $id where `user` = '$user'";
	
	do_sql_transaction($sql);
	
	do_sql_query("alter table `saved_freqtables` drop column `corpus`, drop column `user`");
	
	/* foreign keys in lgcurve_info */
	do_sql_query("alter table lgcurve_info drop key `corpus`, add column `corpus_id` int unsigned NOT NULL after `corpus`");
	
	$sql = [];
	foreach(list_sql_values_as_map("select `corpus`, `id` from `corpus_info`", 'corpus', 'id') as $handle => $id)
		$sql[] = "update `lgcurve_info` set `corpus_id` = $id where `corpus` = '$handle'";
	$sql = array_unique($sql);
	
	do_sql_transaction($sql);
	
	do_sql_query("alter table `lgcurve_info` drop column `corpus`, add unique key `corpus_and_annotation_and_interval`(`corpus_id`,`annotation`,`interval_width`)");
	
	/* a leftover from last time */
	do_sql_query("alter table saved_catqueries drop column `category_list`");
	
	upgrade_db_version_note('3.3.4');
}


/* 3.3.2->3.3.3 */
function upgrade_3_3_2()
{
	/* NB. we don't have db-lib. So,here's the needful table-compose func. */
	$compose_tbl = function(int $db_id) { return TABLE_BASENAME_DB .  '_' . int_to_base_36($db_id); };
	
	/* reforming catquery storage */
	$collate_for_text = get_best_sql_collation(false, false);
	
	$sql_modify = [];
	$sql_updates = [];
	$sql_restore_keys =[];
	
	$sql_modify[] = "alter table `saved_catqueries` add column `date_of_update` timestamp NOT NULL default CURRENT_TIMESTAMP after `corpus_id`";
	
	$sql_modify[] =
		"create table `catquery_codes` (
			`catquery_id`       int unsigned NOT NULL,
			`code`              tinyint(2) unsigned NOT NULL default 0,
			`description`       varchar(255) CHARSET utf8mb4 collate $collate_for_text default '',
			key(`catquery_id`),
			unique key query_and_code(`catquery_id`,`code`)
		) ENGINE=InnoDB ";
	
	$map_for_cat_pp = [];
	
	foreach(get_all_sql_objects('select id as catquery_id, db_id, category_list from saved_catqueries') as $o)
	{
		$cats = [];
		/* enforce the offset starting at 1, cos 0 = not categorised. */
		foreach(explode('|', $o->category_list) as $k=>$c)
			$cats[$k+1] = $c;
		
		/* codes into the category table. */
		$sql_q = 'insert into `catquery_codes` (`catquery_id`, `code`, `description`) values ';
		foreach($cats as $c => $label)
		{
			$map_for_cat_pp["cat[$label]"] = "cat[$c]";
			$sql_q .= " ($o->catquery_id, $c, '$label'),";
		}
		$sql_updates[] = substr($sql_q, 0, -1);
		
		/* modify the corresponding table. */
		$tbl = $compose_tbl($o->db_id);
		/* 1. name refnumber to conc_ix; drop keys first as new keys will be added later. */
		$drops = '';
		foreach(get_all_sql_objects("show keys from `$tbl`") as $o)
			$drops .= "drop key `{$o->Key_name}`, ";
		$sql_modify[] = "alter table `$tbl` $drops change column `refnumber` `conc_ix` bigint unsigned NOT NULL AUTO_INCREMENT primary key";
		/* 2. rename category -> old_category. */
		$sql_modify[] = "alter table `$tbl` change column `category` `old_category` varchar(99) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL";
		/* 3. add the new integer field. */
		$sql_modify[] = "alter table `$tbl` add column `category` tinyint(2) unsigned NOT NULL default 0";
		
		/* fill in the DB category inserts */
		$sql_updates[] = "update `$tbl` set `category` = 0 where old_category IS NULL";
		foreach($cats as $c => $label)
			$sql_updates[] = "update `$tbl` set `category` = $c where old_category = '$label'";
		
		$sql_restore_keys[] = "alter table `$tbl` drop column old_category, add key(`category`)";
	}
	
	foreach(list_sql_values_as_map("select id, postprocess from saved_queries where postprocess like '%cat[%'", 'id', 'postprocess') as $save_id => $pp)
	{
		$altered_pp = escape_sql(strtr($pp, $map_for_cat_pp));
		$sql_updates[] = "update saved_queries set postprocess = '$altered_pp' where id = $save_id";
	}
	
	/* table modifications: do */
	foreach($sql_modify as $sql)
		do_sql_query($sql);
	
	/* data updates: do as transaction */
	do_sql_transaction($sql_updates);
	
	/* with data updating done */
	foreach($sql_restore_keys as $sql)
		do_sql_query($sql);
	
	upgrade_db_version_note('3.3.3');
}


/* 3.3.0->3.3.1 */
function upgrade_3_3_0()
{
	$sql = [];
	
	$sql[] = 'alter table `saved_queries` add column `user_id` int unsigned default NULL after `user`';
	
	$sql[] = 'start transaction';
	
	foreach (list_sql_values_as_map(
					"select  user_info.username as _NAME, user_info.id as _ID 
						from user_info inner join saved_queries 
						on   saved_queries.user = user_info.username",
					'_NAME', '_ID') as $uname => $uid)
		$sql[] = "update saved_queries set user_id = $uid where user = '$uname'";
		
	$sql[] = 'commit';
	
	$sql[] = "alter table `saved_queries` drop column `user`, add key (`user_id`)";
	$sql[] = "optimize table saved_queries";
	
	rehearse_or_do_upgrade_statements($sql, '3.3.1');
}




/* 3.2.996->3.3.0 */
function upgrade_3_2_996()
{
	global $Config;
	
	$sql = [];
	
	/* we've been calling the annotation_info sequence index/column offset "order", but that's an SQL keyword. */
	$sql[] = 'alter table `annotation_info` change column `order` `order_of_att` smallint unsigned NOT NULL default 0';
	
	$sql[]=  'alter table `saved_freqtables` drop column `freqtable_name`';
	
	/* change the savename behaviour for queries. */
	
	$collate_for_savename = get_best_sql_collation(false, false);
	$collate_for_qdata    = deduce_best_sql_bin_collation();
	
	$sql[] = "alter table `annotation_mapping_tables` change column `name`      `description` varchar(255) CHARSET utf8mb4 collate $collate_for_savename default '' ";
	$sql[] = "alter table `saved_queries`             change column `save_name` `savename`    varchar(255) CHARSET utf8mb4 collate $collate_for_savename default '' ";
	
	
	/* sort out the foreign keys in catqueries */
	$sql[] = 'alter table `saved_catqueries` 
					add column `db_id`     int unsigned NOT NULL after `id`, 
					add column `query_id`  int unsigned NOT NULL after `id`, 
					add column `corpus_id` int unsigned NOT NULL after `db_id`';
	
	/* fill new columns using transaction. */
	$sql[] = 'start transaction';
	
	/* corpus_id: */
	foreach(list_sql_values_as_map("select `corpus`, `id` from corpus_info", 'corpus', 'id') as $handle => $id)
		$sql[] = "update `saved_catqueries` set `corpus_id` = $id where `corpus` = '$handle'";
	
	/* db_id: */
	foreach (list_sql_values_as_map("select `dbname`, `id` from saved_dbs", 'dbname', 'id') as $dbn => $id)
		if (preg_match('/^db_cat/', $dbn))
			$sql[] = "update `saved_catqueries` set `db_id` = $id where `dbname` = '$dbn'";
	
	/* query_id */
	foreach(list_sql_values_as_map('select `catquery_name`, `saved_queries`.`id`  as the_id
											from  `saved_catqueries` inner join `saved_queries` 
											     on `catquery_name` = `query_name` 
											where `catquery_name` IS NOT NULL', 'catquery_name', 'the_id')
			as $handle => $id)
		$sql[] = "update `saved_catqueries` set `query_id` = $id where `catquery_name` = '$handle'";
	
	$sql[] = 'commit';
	
	$sql[] = 'alter table `saved_catqueries` 
					drop column `dbname`, 
					drop column `corpus`, 
					drop column `catquery_name`,
					drop column `user`,
					add key (`corpus_id`),
					add key (`query_id`)';
	
	
	/* we can now finally dump dbname */
	$sql[] = 'alter table `saved_dbs` drop column `dbname`';
	
	
	
	/* expand qmode to encompasss "operation". */
	foreach (['saved_queries'=>'query_mode', 'query_history'=>'query_mode'] as $t => $col)
		$sql[] = "alter table `$t` modify column `$col` enum ('cqp', 'sq_case', 'sq_nocase', 'uploaded', 'operation') CHARSET ascii COLLATE ascii_bin NOT NULL";
	
	/* and one leftover needs setting to ascii_bin */
	$sql[] = 'alter table `user_info` modify column `linefeed` enum ("au", "a", "d", "da") CHARSET ascii COLLATE ascii_bin NOT NULL';
	
	/* get rid of query_name, having made sure to rename the cache files correctly. */
	foreach(list_sql_values_as_map("select id, query_name from saved_queries", 'id', 'query_name') as $qid => $old)
	{
		$new = 'Q' . int_to_base_36($qid);
		$sql[] = "php execute-cli.php cqp_file_move $old $new";
	}
	$sql[] = 'alter table `saved_queries` drop column `query_name`'; 
	
	/* fix subcorpus savenames */
	$sql[] = "alter table `saved_subcorpora` change column `name` `savename` varchar(255) CHARSET utf8mb4 collate $collate_for_savename default '' ";
	
	/* fix matrix savenames */
	$sql[] = "alter table `saved_matrix_info` modify column `savename` varchar(255) CHARSET utf8mb4 collate $collate_for_savename default '' ";
	
	/* fix colour schemes in corpora */
	$sql[] = "alter table `corpus_info` change column `css_path` `colour_scheme` varchar(1024) CHARSET utf8mb4 collate $collate_for_qdata default '~blue'";
	foreach(
			['aqua','blue','brown','dusk','gold','green','lime','navy','neon','purple','red','rose','teal','yellow'] 
			as $col)
		$sql[] = "update `corpus_info` set colour_scheme = '~$col' where colour_scheme = '../css/CQPweb-$col.css'";
	
	/* add new altview control field */
	$sql[] = 'alter table corpus_info add column `alt_context_hide_empty` tinyint(1) NOT NULL default 1 after alt_context_word_att';
	
	
	/* push on a bit with transitioning to user_id/corpus_id as foreign keys instead of handles */
	
	$handle_map_users   = list_sql_values_as_map("select `username`, `id` from user_info",   'username', 'id');
	$handle_map_corpora = list_sql_values_as_map("select `corpus`,   `id` from corpus_info", 'corpus',   'id');
	
	/* saved matrix info */
	$sql[] = "alter table `saved_matrix_info` add column `user_id` int unsigned NOT NULL AFTER `user`";
	$sql[] = "alter table `saved_matrix_info` add column `corpus_id` int unsigned NOT NULL AFTER `corpus`";
	
	$sql[] = 'start transaction';
	foreach($handle_map_users as $username => $id)
		$sql[] = "update `saved_matrix_info` set user_id   = $id where `user`   = '$username'";
	foreach($handle_map_corpora as $corpus => $id)
		$sql[] = "update `saved_matrix_info` set corpus_id = $id where `corpus` = '$corpus'";
	$sql[] = 'commit';
	
	$sql[] = "alter table `saved_matrix_info` drop column `user`";
	$sql[] = "alter table `saved_matrix_info` drop column `corpus`";
	
	/* corpus_metadata_variable */
	$sql[] = "alter table `corpus_metadata_variable` add column `corpus_id` int unsigned NOT NULL AFTER `corpus`";
	
	$sql[] = 'start transaction';
	foreach($handle_map_corpora as $corpus => $id)
		$sql[] = "update `corpus_metadata_variable` set `corpus_id` = $id where `corpus` = '$corpus'";
	$sql[] = 'commit';
	
	$sql[] = "alter table `corpus_metadata_variable` drop column `corpus`";
	$sql[] = "alter table `corpus_metadata_variable` add key(`corpus_id`)";
	
	/* saved_restrictions */
	$sql[] = "alter table `saved_restrictions` add column `corpus_id` int unsigned NOT NULL AFTER `corpus`";
	
	$sql[] = 'start transaction';
	foreach($handle_map_corpora as $corpus => $id)
		$sql[] = "update `saved_restrictions` set `corpus_id` = $id where `corpus` = '$corpus'";
	$sql[] = 'commit';
	
	$sql[] = "alter table `saved_restrictions` drop column `corpus`";
	$sql[] = "alter table `saved_restrictions` add key(`corpus_id`)";
	
	/* xml_visualisations */
	$sql[] = "alter table `xml_visualisations` add column `corpus_id` int unsigned NOT NULL AFTER `corpus`";
	
	$sql[] = 'start transaction';
	foreach($handle_map_corpora as $corpus => $id)
		$sql[] = "update `xml_visualisations` set `corpus_id` = $id where `corpus` = '$corpus'";
	$sql[] = 'commit';
	
	$sql[] = "alter table `xml_visualisations` drop column `corpus`";
	$sql[] = "alter table `xml_visualisations` add key(`corpus_id`)";
	
	
	/* introduce new table for plugin activations */
	$sql[] = "CREATE TABLE `plugin_activations` (
				`plugin_reg_id`              int unsigned NOT NULL,
				`corpus_id`                  int unsigned NOT NULL,
				`access_level`               tinyint(2) unsigned NOT NULL default 0,
				key (`corpus_id`)
			) ENGINE=InnoDB ";
	
	
	
	
	##################################################################################################################
	
	rehearse_or_do_upgrade_statements($sql, '3.3.0');
	
	##################################################################################################################
	
	
	if ($Config->rehearse)
		return;
	/* msg & optimise table command not reached till --rehearse is turned off. */ 	
	
	
	echo <<<END_OF_MESSAGE
	
		============================================================================
		Database redesign for v3.3.0 - including Unicode reformatting - is complete!
		
		The full SQL database will now be optimised. This may take some time. 
		============================================================================
	
	
	END_OF_MESSAGE;
	
	$n_opt_done = 0;
	
	foreach (list_sql_values("show tables") as $tbl)
	{
		optimise_sql_table($tbl);
		$n_opt_done++;
		if (0 == ($n_opt_done % 10))
			echo "\n\t$n_opt_done\ttables optimised!";
	}
}




/* 3.2.995->3.2.996 */
function upgrade_3_2_995()
{
	global $Config;
	
	$sql = [];
	

	/* text metadata tables: change a coupla column names. */
	foreach(list_sql_values("show tables like 'text_metadata_for_%'") as $tbl)
	{
		$sql[] = "alter table `$tbl` change column `cqp_begin` `cpos_begin` bigint unsigned NOT NULL default 0";
		$sql[] = "alter table `$tbl` change column `cqp_end`   `cpos_end`   bigint unsigned NOT NULL default 0";
	}
	
	
	/* text metadata tables: change to new naming pattern */
	foreach (list_sql_values_as_map("select id, corpus from corpus_info", 'id', 'corpus') as $id => $handle)
	{
		$old_table = "text_metadata_for_$handle";
		if (!is_real_sql_table($old_table))
			continue;
		$new_table = '_txmd_' . int_to_base_36($id);
		$sql[] = "rename table `$old_table` to `$new_table`"; 
	}
	
	
	/* 
	 * freqtable name changes: 
	 * ----------------------
	 * 
	 * compiled as two groups, updates and renames, then merged afterwards. 
	 */
	$updates = ['start transaction'];
	$renames = [];
	
	$existent_ft_tables_corpus = list_sql_values("show tables like 'freq_corpus_%'");
	$existent_ft_tables_sc     = list_sql_values("show tables like 'freq_sc_%'");
	
	/* we go corpus by corpus. */
	foreach(list_sql_values_as_map("select id, corpus from corpus_info", 'id', 'corpus') as $c_id => $c)
	{
		$new_corpus_basename = '_frqc_' . int_to_base_36($c_id);
		
		$atts = list_sql_values("select `handle` from `annotation_info` where `corpus` = '$c' order by `handle`"); 
		/* this gives an order which is arbitrary but consistent. */
		
		/* every corpus has a "word" freqtable. */
		$newname_word = $new_corpus_basename . '_' . int_to_base_36(0, 2);
		if (in_array("freq_corpus_{$c}_word", $existent_ft_tables_corpus))
			$renames[] = "rename table `freq_corpus_{$c}_word` to `$newname_word`";
		else
			echo "\nwarning: -- expected frequency-table component 'freq_corpus_{$c}_word' not found, could not be renamed to '$newname_word'";
		
		/* Since word (not in the annotation_info) is the 0 column, the order starts @ 1. */
		$order = 1;
		
		
		/* We can conveniently populate the "order" numbers into annotation at the same time, since the freqtable names use those. 
		 * It doesn't matter that we end up using arbitrary orders for existing corpora.  */
		
		/* rename the freqtable for each att other than word. */
		foreach($atts as $a)
		{
			$newname = $new_corpus_basename . '_' . int_to_base_36($order, 2);
			
			if (in_array("freq_corpus_{$c}_{$a}", $existent_ft_tables_corpus))
				$renames[] = "rename table `freq_corpus_{$c}_{$a}` to `$newname`";
			else
				echo "\nwarning: -- expected frequency-table component 'freq_corpus_{$c}_{$a}' not found, could not be renamed to '$newname'";
			$updates[] = "update `annotation_info` set `order` = $order where `corpus` = '$c' and `handle` = '$a'";
			$order++;
		}
		
	}
	
	/* OK, that's the corpus freqtables dealt with - now we have to loop across all the Scope saved FTs. */
	foreach(get_all_sql_objects("select * from saved_freqtables") as $ft)
	{
		$new_basename = '_frqs_' . int_to_base_36($ft->id);
		$updates[] = "update `saved_freqtables` set `freqtable_name` = '$new_basename' where `id` = $ft->id";
		
		$newname_word = $new_basename . '_' . int_to_base_36(0, 2);
		if (in_array("{$ft->freqtable_name}_word", $existent_ft_tables_sc))
			$renames[] = "rename table `{$ft->freqtable_name}_word` to `$newname_word`";
		else
			echo "\nwarning: -- expected frequency-table component '{$ft->freqtable_name}_word' not found, could not be renamed to '$newname_word'";
		
		/* reset the order for each FT. we always match order to indexes in $atts, as above, so they'll match */
		$order = 1;
		
		/* rename the freqtable for each att, plus for word. */
		foreach($atts as $a)
		{
			$newname = $new_basename . '_' . int_to_base_36($order, 2);
			if (in_array("{$ft->freqtable_name}_{$a}", $existent_ft_tables_sc))
				$renames[] = "rename table `{$ft->freqtable_name}_{$a}` to `$newname`";
			else 
				echo "\nwarning: -- expected frequency-table component '{$ft->freqtable_name}_{$a}' not found, could not be renamed to '$newname'";
			$order++;
		}
	}
	
	$updates[] = 'commit';
	
	$sql = array_merge($sql, $updates, $renames);
	
	
	/* idlink name change */
	$idlink_tables = list_sql_values("show tables like 'idlink\_xml\_%'");
	foreach(get_all_sql_objects("select * from xml_info") as $x)
		if (METADATA_TYPE_IDLINK == $x->datatype)
			if (in_array("idlink_xml_{$x->corpus}_{$x->handle}", $idlink_tables))
				$sql[] = "rename table `idlink_xml_{$x->corpus}_{$x->handle}` to `" . '_idmd_' . int_to_base_36($x->id) . '`';

	
	
	/* standardising save_date treatment. */
	$sql[] = 'alter table `saved_freqtables`  change column `create_time`       `cache_time` int unsigned NOT NULL DEFAULT 0';
	$sql[] = 'alter table `saved_queries`     change column `time_of_query`     `cache_time` int unsigned NOT NULL DEFAULT 0';
	$sql[] = 'alter table `saved_queries`     add column    `date_of_user_save` timestamp NOT NULL default CURRENT_TIMESTAMP after `save_name`';
	$sql[] = 'update      `saved_queries`     set           `date_of_user_save` = FROM_UNIXTIME(`cache_time`)';
	$sql[] = 'alter table `saved_matrix_info` add column    `date_of_user_save` timestamp NOT NULL default CURRENT_TIMESTAMP after `create_time`';
	$sql[] = 'update      `saved_matrix_info` set           `date_of_user_save` = FROM_UNIXTIME(`create_time`)';
	$sql[] = 'alter table `saved_matrix_info` drop column   `create_time`';
	$sql[] = 'alter table `saved_subcorpora`  add column    `date_of_user_save` timestamp NOT NULL default CURRENT_TIMESTAMP after `user`';
	
	
	/* change mapping tables to JSON. */
	foreach(list_sql_values_as_map("select * from annotation_mapping_tables", 'handle', 'mappings') as $h => $mt)
	{
		$newmap = NULL; 
		$err = NULL;
		if (!translate_perl_hash_to_json($mt, $newmap, $err))
			exiterror("Couldn't translate mapping table $h: errors reported are\n\t". implode("\n\t", $err)."\n");
		
		$newmap = escape_sql($newmap);
		$sql[] = "update annotation_mapping_tables set mappings = '$newmap' where handle = '$h'";
	}
	
	
	/* switch to using subcorpus IDs in matrix_info */
	$sql[] = 'alter table `saved_matrix_info` add column `subcorpus_id`   int unsigned default NULL after `subcorpus`';
	
	/* probably not needed as SC-based matrices weren't available prior to 3.3.1 - but just in case. */
	foreach (list_sql_values("select distinct(subcorpus) from `saved_matrix_info` where subcorpus != ''") as $sc)
		$sql[] = "update `saved_matrix_info` set `subcorpus_id` = $sc where `subcorpus` = '$sc'";
	
	$sql[] = 'alter table `saved_matrix_info` drop column `subcorpus`';
	
	
	/* changes for alignment */
	$sql[] = 'alter  table `alignment_info`    add column `corpus_id` int unsigned default NULL';
	$sql[] = 'alter  table `alignment_info`    add column `target_id` int unsigned default NULL';
	foreach(list_sql_values_as_map("select corpus, id from corpus_info", 'corpus', 'id') as $c => $id)
	{
		$sql[] = "update `alignment_info` set corpus_id = $id where `corpus` = '$c'";
		$sql[] = "update `alignment_info` set target_id = $id where `target` = '$c'";
	}
	$sql[] = 'alter  table `alignment_info`    drop column `corpus`';
	$sql[] = 'alter  table `alignment_info`    drop column `target`';
	$sql[] = 'alter  table `alignment_info`    add key(`corpus_id`)';
	
	
	/* tidy up some rubbish column names */
	$sql[] = 'alter table `text_metadata_values`  change column `category_num_files` `n_texts`     int unsigned NOT NULL default 0';
	$sql[] = 'alter table `text_metadata_values`  change column `category_num_words` `n_tokens` bigint unsigned NOT NULL default 0';
	
	
	/* add the user render cache table */
	$sql[] = "CREATE TABLE `user_render_cache` (
			`id`                         int unsigned NOT NULL AUTO_INCREMENT,
			`user_id`                    int unsigned NOT NULL,
			`corpus_id`                  int unsigned NOT NULL,
			`cache_time`                 int unsigned NOT NULL default 0,
			`conc_kwicview`              tinyint(1) NOT NULL default 1,
			`conc_show_all_hits`         tinyint(1) NOT NULL default 0,
			`conc_per_page`              smallint unsigned default 0,
			`conc_show_align_att`        varchar(20) CHARSET ascii COLLATE ascii_bin default NULL,
			`context_with_tags`          tinyint(1) NOT NULL default 0,
			`context_altview`            tinyint(1) NOT NULL default 0,
			`context_size`               smallint unsigned default 0,
			`context_show_align_att`     varchar(20) CHARSET ascii COLLATE ascii_bin default NULL,
			`history_per_page`           smallint unsigned default 0,
			`colloc_per_page`            smallint unsigned default 0,
			`table_per_page`             smallint unsigned default 0,
			key `user_corpus_id` (`user_id`, `corpus_id`),
			primary key (`id`)
		) ENGINE=InnoDB ";
	
	rehearse_or_do_upgrade_statements($sql, '3.2.996');
}


/* 3.2.994->3.2.995 */
/* this func is for the utf8 upgrade + the grand renaming of dbtables.*/
function upgrade_3_2_994()
{
	/* this can be a long'un. */
	upgrade_db_longchange_pause();
	
	
	global $Config;
	
	$m = NULL;
	
	$sql = [];
	
	if ($Config->rehearse)
		echo "Running the upgrade function *in rehearsal mode*; nothing in the DB will actually change\n\n";
	
	abort_on_ancient_sql_server();
	
	
	/* Lots of prep to do for this one .... */
		
	/* note, depending on what changes we might be able to get away with using the maps for a few more versions.... */
	global $last_changed_version;
	if ('3.3.0' == $last_changed_version || '3.2.' == substr($last_changed_version, 0, 4))
	{
		/* we CAN use mapping from create-statements! */
		
		/* let's not gunge up the global namespace with this..... */
		$map_extract = function($create)
		{
			$m = NULL;
			
			/* this is pretty darn hideous, but it should work. */
			$s = trim($create);
			
			/* top n tail */
			$s = preg_replace('/^CREATE TABLE `.*?\(/', '', $s);
			$s = preg_replace('/\)[^)]*$/', '', $s);
			
			/* scrub comments, empty lines */
			$s = preg_replace('-/\*.*?\*/-', '', $s);
			$s = preg_replace("/#.*?\n/", "\n", $s);
			$s = preg_replace("/\n\s+\n/", "\n", $s);
			$s = trim($s);
			
			/* normalise decl as lines. */
			$blob = '';
			foreach (explode("\n", $s) as $raw_l)
			{
				$l = trim($raw_l);
				$blob .= $l;
				if ( ($l[0] ?? '') == '`' && ($l[-1] ?? '') == ',')
					$blob .= "@@@";
			}
			
			/* extract a key=>val map from the lines which should now be better behaved. */
			$map = [];
			
			foreach(explode(',@@@', $blob) as $def_s)
				if (preg_match('/^`(\w+)`\s+(.*)$/', $def_s, $m)) /* regex excludes 'primary key etc' */
					$map[$m[1]] = $m[2];
				
			return $map;
		};
	}
	else 
		$map_extract = false;
	
	
	/* ===================================
	 * NOW: upgrade the system to utf8mb4.
	 * =================================== */
	
	$sql_creates = get_sql_create_tables();
	
	/* utf8_general_ci: change to best ai / ci (note unicode_ci is treated as equiv) */
	$best_for_general = get_best_sql_collation(false, false);
	
	/* utf8_bin: might be a substitute for as / cs , OR actually _bin. */  
	$best_for_bin_really = deduce_best_sql_bin_collation();
	$best_for_bin_as_cs  = get_best_sql_collation(true, true);
	
	/* first step: change database level */
	$supercolum_charset = "CHARACTER SET utf8mb4 COLLATE " . deduce_best_sql_bin_collation();
	$sql[] = "alter database `{$Config->sql_schema}` $supercolum_charset";
	
	/* now, add all the best collations to the system_info .... 
	 * nb, this is a bit of a nasty hack, see treatment of the sql array in the rehearse_or_do function. */
	$sql[] = "php execute-cli.php register_all_best_sql_collations";
	
	
	/* next step: 
	        for each table, for each column, if it is char/varchar/($SIZE)text, get its new datatype. */
	foreach (list_sql_values_as_map("show table status", 'Name', 'Collation') as $tbl => $tbl_collate)
	{
		/* collect the statements for this table and then merge to $sql (allows us to abort if we wish) */
		$mod_stmts = [];
		
		/* if a map is hanging around, get rid */
		$field_map = false;
		
		/* put into this array the names of any fields which need changing to ascii if they are utf8 (rather than utf8mb4) */
		$change_to_handle = [];
		$change_any_to_handle = false;
		
		/* first, change the table collate */ 
		if (preg_match('/^utf8_/', $tbl_collate))
			$mod_stmts[] =  "alter table `$tbl` $supercolum_charset ";
		/* future policy is that table-level charset/collate won't be used. */
		
		/* we're going to assume that in this table, utf8_bin really means "binary data" ... if it's in a context where bin = as_cs, we'll change later */
		$best_for_bin = $best_for_bin_really;
		
		
		/* 
		 * set up any specific params based on what kind of table this is 
		 */
		switch (true)
		{
		case 'xml_metadata_values' == $tbl:
			if (!isset($sql_creates['xml_metadata_values']))
				$sql_creates['xml_metadata_values'] = $sql_creates['xml_values']; // so that that create statemetn will apply.
			// AND FALLTHRU
			
		case isset($sql_creates[$tbl]):
			/* it's a builtin table... so we can get a field map from the create table stmt
			 * 
			 * but note, it WON'T WORK if we're targeting an ultimate later version than 3.3.0
			 * because other things will have changed, so getting a map from, say, 3.3.14 will break.
			 * 
			 * See if(...) testing version above. 
			 * 
			 * This will malfunction for tables whose name has changed prior to now, note - liuke annotation _metadata.
			 * 
			 * Actually, the only one it's known to cause a problem for is xml_metadata_values. 
			 * That is patcched abvove. 
			 */
			if ($map_extract)
				$field_map = $map_extract($sql_creates[$tbl]);
			break;
			
		case preg_match('/^db_(dist|sort|colloc|catquery)/', $tbl, $m):
			/* it's a user-datablob */
			switch($m[1])
			{
			case 'dist':
				$change_any_to_handle = true;
				break;
				
			case 'sort':
 			case 'colloc':
				/* string fields other than text_id contain language data */ 
				$change_to_handle[] = 'text_id';
				$best_for_bin = $best_for_bin_as_cs;
				break;
				
			case 'catquery':
				$change_to_handle[] = 'category';
				break;
			}
			break;
			
		case preg_match('/^_fmtx_/', $tbl):
			/* it's a feature matrix */
			$change_to_handle[] = 'obj_id';
			break;
			
			 /* FTs contain word data. If these are bin, it's for actual p-att content that is as/cs. */
		case preg_match('/^freq_corpus_/', $tbl):
			/* it's a corpus FT */
		case preg_match('/^freq_sc_/', $tbl):
			/* it's a subcorpus FT */
			$best_for_bin = $best_for_bin_as_cs;
			break;
			
		case preg_match('/^_fcti_/', $tbl):
			/* it's a frequency text index -- any utf8_bin needs converting to ascii bin */
			$change_any_to_handle = true;
			break;
			
		case preg_match('/^idlink_xml/', $tbl):
			/* it's an idlink metadata */
			$change_to_handle[] = '__ID';
			break;
			
		case preg_match('/^text_metadata_for_/', $tbl):
			/* it's a text metadata */
			$change_to_handle[] = 'text_id';
			break;
			
		case preg_match('/^__(freqmake|tempfreq|_?idlink_temp)/', $tbl): 
			/* it's a temporary table; leave it alone. */
			continue 2;
			
		default:
			echo "Warning: TABLE UNACCOUNTED FOR: $tbl\n";
			continue 2;
		}
		
		/* 
		 * ok, so now we've prepped, let's go col by col 
		 */
		
		foreach (get_all_sql_objects("show full columns from $tbl", 'Field') as $id => $col)
		{
			/* following line will skip non-textual and non-utf8 cols. */ 
			if (empty($col->Collation) || !preg_match('/^utf8_/', $col->Collation))
				continue;
			
			if ($field_map && isset($field_map[$id]))
			{
				/* it's EASYYYY! */
				$mod_stmts[] = "alter table `$tbl` modify column `$id` {$field_map[$id]} ";
				continue;
			}
			
			/* conversions! There are only 3 possibilities: general_ci, bin, unicode_ci (and the last of these is super-rare) */
			switch($col->Collation)
			{
			case 'utf8_general_ci':
			case 'utf8_unicode_ci':
				$new_collate = "CHARACTER SET utf8mb4 collate " . $best_for_general;
				break;
				
			case 'utf8_bin':
				if ($change_any_to_handle || in_array($id, $change_to_handle))
					$new_collate = "CHARACTER SET ascii COLLATE ascii_bin";
				else
					$new_collate = "CHARACTER SET utf8mb4 collate " . $best_for_bin;
				break;
			}
			
			/* if we change the collate witohut supplying "NOT NULL" where needed, it goes back to Null? YES. */ 
			$NULL_STMT = ('NO' == $col->Null ? 'NOT NULL' : '');
			
			/* if we change the collate without re-specifying the default, where needed, it goes back to NULL. */ 
			if (is_null($col->Default) || 'NULL' == $col->Default)
				$DEFAULT_STMT = ('NO' == $col->Null ? '' : 'DEFAULT NULL'); 
			else
				$DEFAULT_STMT = "DEFAULT '$col->Default'";
			
			$mod_stmts[] = "alter table `$tbl` modify column `$id` {$col->Type} $new_collate $NULL_STMT $DEFAULT_STMT ";
		}
		
		$sql = array_merge($sql, $mod_stmts);
	}

	
	/* the following must come after the above, cos we need the old-style db table names for the above to work. */
	
	
	
	
	
	
	/* dbname: get rid, after changing all table names.*/
	$map_db_name_to_id = list_sql_values_as_map("select `dbname`, `id` from `saved_dbs`", 'dbname', 'id');

	/* rename the cpos columns, and change the database table names */
	foreach($map_db_name_to_id as $dbn => $id)
	{
		if (is_real_sql_table($dbn))
		{
			$sql[] = "alter  table `$dbn` change column `beginPosition` `cpos_begin` bigint unsigned NOT NULL default 0";
			$sql[] = "alter  table `$dbn` change column `endPosition`   `cpos_end`   bigint unsigned NOT NULL default 0";
			$sql[] = "rename table `$dbn` to `_dblb_" . int_to_base_36($id) . '`';
		}
	}

	/* get rid of the DB names lodged in postprocess strings */
	$sql[] ='start transaction';
	foreach (list_sql_values_as_map("select id, postprocess from saved_queries where postprocess like '%[db\\_colloc%'", 'id', 'postprocess') as $qid => $ppstring_old)
	{
		/* the things look like this: coll[db_colloc_dh516aqu7hJ~lemma~  */
		$ppstring = escape_sql(preg_replace('/\bcoll\[db_colloc_\w+~/', 'coll[', $ppstring_old));
		$sql[] = "update `saved_queries` set `postprocess` = '$ppstring' where `id` = $qid";
	}
	$sql[] = 'commit';
	
	rehearse_or_do_upgrade_statements($sql, '3.2.995');
}




/* 3.2.993->3.2.994 */
function upgrade_3_2_993()
{
	global $Config;
	
	$sql = [];
		
	/* 
	 * PREFACE TO UTF8MB4 :: seek any (nonprimary) indexes of length 255, and shorten them so there is no error when the charset changes. 
	 */
	foreach(list_sql_values("show tables") as $tbl)
	{
		foreach(get_all_sql_objects("show index from `$tbl`") as $o)
		{
			if (255 == (int)$o->Sub_part)
			{
				if (1 != (int)$o->Seq_in_index)
					exiterror("Bug in system: index sub part not accounted for!!!!!\n" . print_r($o) . "\nPlease report this to the developers.");
				$sql[] = "alter table `$tbl` drop key `$o->Key_name`, add key (`$o->Key_name`(191))";
			}
		}
	}
	
	/* To make it possible to correctly find their handles: */
	$sql[] = 'rename table 
					`xml_metadata`        to `xml_info`,  
					`annotation_metadata` to `annotation_info`,  
					`corpus_alignments`   to `alignment_info`     ';
	
	rehearse_or_do_upgrade_statements($sql, '3.2.994');
}


/* 3.2.992->3.2.993 */
function upgrade_3_2_992()
{
	/* this one takes a VERY long time to run (due to all the mucking about with freq table unique constraints and keys) */
	upgrade_db_longchange_pause();
	
	$sql = [];
	
	/* do a ton of updating for saved_dbs */
	$sql = array_merge($sql, [
			'alter table `system_processes` drop primary key, change column `dbname` `table_name` varchar(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL',
			'alter table `system_processes` change column `process_id` `old_proc_id` varchar(15)',
			'alter table `system_processes` add    column `process_id` int unsigned NOT NULL FIRST',
			'update      `system_processes` set process_id = cast(old_proc_id AS UNSIGNED)',
			'alter table `system_processes` drop   column `old_proc_id` ',
			'alter table `system_processes` add    key(`process_id`)',
			
			'alter table `saved_dbs` change  column `create_time` `cache_time` int unsigned NOT NULL DEFAULT 0',
			'alter table `saved_dbs` drop primary key',
			'alter table `saved_dbs` add column     `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST',
			'alter table `saved_dbs` change column  `db_type` `old_db_type`   varchar(15) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL',
			'alter table `saved_dbs` add column     `type` tinyint(2) unsigned NOT NULL default 0 AFTER `id`',
			'start transaction',
			'update      `saved_dbs` set `type` = ' . DB_TYPE_DIST     . ' where old_db_type = "dist"',
			'update      `saved_dbs` set `type` = ' . DB_TYPE_COLLOC   . ' where old_db_type = "colloc"',
			'update      `saved_dbs` set `type` = ' . DB_TYPE_SORT     . ' where old_db_type = "sort"',
			'update      `saved_dbs` set `type` = ' . DB_TYPE_CATQUERY . ' where old_db_type = "catquery"',
			'commit',
			'alter table `saved_dbs` drop column `old_db_type`',
			'alter table `saved_dbs` drop column `saved`',
			'alter table `saved_dbs` drop key    `user`',
			'alter table `saved_dbs` add key     `param_lookup_index` (`cqp_query`(60), `query_scope`(60),`postprocess`(60))',
			'alter table `saved_dbs` add column  `corpus_id` int unsigned NOT NULL after `cache_time`'
	]);
	
	$map_corpus_handle_to_id = list_sql_values_as_map("select id, corpus from corpus_info", 'corpus', 'id');
	
	$sql[] = 'start transaction';

	foreach(list_sql_values("select distinct(`corpus`) from saved_dbs") as $handle)
		$sql[] = "update `saved_dbs` set corpus_id = {$map_corpus_handle_to_id[$handle]} where `corpus` = '$handle'";
	
	$sql[] = 'commit';

	$sql[] = 'alter table `saved_dbs` drop key `corpus`, drop column `corpus`, add key (`corpus_id`)';

	

	/* for each TIMESTAMP col, go through, and if it is an oldstyle "0000-" value, change to the new ZERO. 
	 *          =========                                                                                     */ 
	
	$sql[] = "set time_zone = '+00:00'";
	
	foreach (array(
			['corpus_info',              'date_of_indexing'],
			['query_history',            'date_of_query'],
			['system_longvalues',        'date_of_storing'],
			['system_messages',          'date_of_posting'],
			['user_info',                'last_seen_time'],
			['user_info',                'acct_create_time'],
			['user_installer_processes', 'last_status_change'],
		) as $pair)	
		$sql[] = "update  `{$pair[0]}` 
					set   `{$pair[1]}` =    '1970-01-01 00:00:01' 
					where `{$pair[1]}` like '0000-%' 
					or    `{$pair[1]}` like '1970-%'";       /* standardise any off-by-one 1970 values as well, while we're at it. */
	/* old servers with ancient 0000 timestamps should now be all sorted. 
	
	
	/* alter the design of text meta to store the sizes of texts more coherently. */
	foreach (list_sql_values("show tables like 'text_metadata_for_%'") as $m_tbl)
		$sql[] = "alter table `$m_tbl` change column `words` `n_tokens` bigint unsigned not NULL default 0";
	
	/* alter the design of freq tables to use a partial nonunique key */
	foreach (array_merge(
					list_sql_values("show tables like 'freq_corpus_%'"), 
					list_sql_values("show tables like 'freq_sc_%'")
			)
			as $f_tbl)
	{
		/* we need to do it this way because the key on "item" may or may not be primary, depending on the age of the FT. */
		foreach(get_all_sql_objects("show keys from $f_tbl") as $o)
			$sql[] = "alter table `$f_tbl` drop key `{$o->Key_name}`";
		$sql[] = "alter table `$f_tbl` add key(`item`(191))";
		/* so the indexing doesn't break when a varchar-255 becomes utf8mb4 */
		/* NB. Nothing now enforces uniqueness: we can't apply a unique index to the full length of item. */
	}
	
	rehearse_or_do_upgrade_statements($sql, '3.2.993');
}



/* 3.2.991->3.2.992 */
function upgrade_3_2_991()
{
	$sql = [];
	
	/* remove excess 000s from featmatrix names, and switch to new basename */
	foreach(list_sql_values("show tables like 'featmatrix%'") as $tbl)
	{
		list(,$id36) = explode('_', $tbl);
		while (6 < strlen($id36))
			if ($id36[0] != '0')
				break;
			else
				$id36 = substr($id36, 1);
		$new_tbl = '_fmtx_' . $id36;
		
		$sql[] = "alter table `$tbl` rename `$new_tbl`";
	}
	
	/* NOTE:
	 * 
	 * The TABLE_BASENAME constants are not used in case their value changes in later versions.
	 */
	

	/* switch to new basenames for corpus freq indexes. */
	foreach(list_sql_values("show tables like 'freq_text_index_%' ") as $tbl)
	{
		$c_name = str_replace('freq_text_index_', '', $tbl);
		if (false === ($id = get_sql_value("select `id` from `corpus_info` where `corpus` = '$c_name'")))
			continue; /* don't rename stray tables belonging to deleted corpora */
		$new_tbl = '_fcti_' . int_to_base_36($id);
		$sql[] = "alter table `$tbl` rename `$new_tbl`";
	}
	
	
	/* deal with the foreign key of user_macros */
	$sql[] = 'alter table `user_macros` add column `user_id` int unsigned NOT NULL AFTER `user`';
	foreach(list_sql_values("select distinct(`user`) from `user_macros` ") as $uname)
		if(false !== ($macro_owner_id = get_sql_value("select id from user_info where username='$uname'")))
			$sql[] = "update `user_macros` set `user_id` = $macro_owner_id where `user` = '$uname'";
		else
			$sql[] = "delete from user_macros where user = '$uname'";
	/* the "if" above allows for a case where a since-deleted user has left macros, which prior to 3.3.1 was possible. */
	
	/* before we drop user, we have to drop the keys it is involved in (whose names we don't know, 
	 * because we are seeking a joint key with macro_name when it was already a key itself). */
	foreach(get_all_sql_objects("show keys from user_macros") as $o)
		if ('user' == $o->Column_name)
		{
			$drop = "alter table `user_macros` drop key `$o->Key_name`";
			if (!in_array($drop, $sql))
				$sql[] = $drop;
		}
	$sql[] = 'alter table `user_macros` drop column `user`';
	$sql[] = 'alter table `user_macros` add unique key `user_macro_name` (`user_id`, `macro_name`)';

	rehearse_or_do_upgrade_statements($sql, '3.2.992');
}





/* 3.2.40->3.2.991 */
function upgrade_3_2_40()
{
	global $Config;
	/* because this is the first of a long chain of upgrades, check if a pause is wanted. */
	if (!$Config->rehearse)
		upgrade_db_longchange_pause();
	
	/* let's get the boring stuff out of the way first */
	$sql = array(
			'alter table `corpus_info` drop column `public_freqlist_desc`',
			'alter table `plugin_registry` modify column `type` int unsigned NOT NULL default 0',
			/* just in case */
			'drop table if exists `user_render_cache`',
			'drop table if exists `user_view_cache`',
			
			/* TIMESTAMPS: timezones and field confusion afflicted the fixing last time. Let's sort it out. Set time zone, then correct the cols. */
			"set time_zone = '+00:00'",
			'alter table `user_info` modify column `last_seen_time`   timestamp NOT NULL default "1970-01-01 00:00:01"',
			'alter table `user_info` modify column `acct_create_time` timestamp NOT NULL default CURRENT_TIMESTAMP',
			
			/* adding ids to tables that lack them: the beginning */
			'alter table `saved_freqtables`    drop primary key',
			'alter table `saved_freqtables`    add column `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST', 
			/* we can't change the primary key on saved_queries while it has > 1 FULLTEXT keys (silly mysql bug). So, drop all but one, and add them back after. */
			'alter table `saved_queries` drop key `query_scope`, drop key `postprocess`',
			'alter table `saved_queries` add column `id` bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST', 
			'alter table `saved_queries` add FULLTEXT KEY `query_scope` (`query_scope`)',
			'alter table `saved_queries` add FULLTEXT KEY `postprocess` (`postprocess`)',
			'alter table `annotation_metadata` drop primary key', 
			'alter table `annotation_metadata` add column `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST',
			
			/* some extra cleanup in annotation info while we're at it */
			'alter table `annotation_metadata` add column `order`             smallint unsigned NOT NULL default 0 AFTER `corpus`, add unique key (`corpus`, `handle`)',
			'alter table `annotation_metadata` add column `ft_required`       tinyint(1) NOT NULL default 1 AFTER `description`',
			'alter table `annotation_metadata` add column `case_sensitive`    tinyint(1) NOT NULL default 1 AFTER `ft_required`',
			'alter table `annotation_metadata` add column `accent_sensitive`  tinyint(1) NOT NULL default 1 AFTER `ft_required`',
			
			'alter table `annotation_template_content` add column `ft_required`       tinyint(1) NOT NULL default 1 AFTER `description`',
			'alter table `annotation_template_content` add column `case_sensitive`    tinyint(1) NOT NULL default 1 AFTER `ft_required`',
			'alter table `annotation_template_content` add column `accent_sensitive`  tinyint(1) NOT NULL default 1 AFTER `ft_required`',			
			
			/* apply new CI/CS , AI/AS to corpus_info too (for attribute "word") */
			'alter table `corpus_info` change column `uses_case_sensitivity` `case_sensitive` tinyint(1) NOT NULL default 0',
			'alter table `corpus_info` add column `accent_sensitive` tinyint(1) NOT NULL default 0 AFTER `case_sensitive`', 	
	);
	
	rehearse_or_do_upgrade_statements($sql, '3.2.991');
}


/* 3.2.39->3.2.40 */
function upgrade_3_2_39()
{
	$sql = array();
	$run = array();
	
	$result = do_sql_query("select * from xml_metadata where `datatype` = " . METADATA_TYPE_IDLINK);
	while ($o = $result->fetch_object())
	{
		$tbl = "idlink_xml_{$o->corpus}_{$o->handle}";
		if (get_sql_value("show tables like '$tbl'")) /* if the idlink table exists ... */
		{
			if (false === get_sql_value("show columns from `$tbl` like '__DATA'")) /* if the table doesn't exist */
				$sql[] = "alter table `$tbl` add column `__DATA` longblob";
			$run[] = "php execute-cli.php update_idlink_item_size_data {$o->corpus} {$o->handle}";
		}
	}
	
	foreach ($sql as $q)
		do_sql_query($q);

	upgrade_db_version_note('3.2.40');
	
	if (empty($run))
		return;
	
	echo <<<END_OF_MESSAGE

	======================================================================
	Now running data insertion processes for new columns.
	======================================================================


END_OF_MESSAGE;
	
	sleep(1);
	
	foreach($run as $r)
		system($r);
	
	echo <<<END_OF_MESSAGE

	======================================================================
	Data insertion processes complete. .
	======================================================================


END_OF_MESSAGE;
	
	
}




/* 3.2.36->3.2.37 */
function upgrade_3_2_36()
{
	echo <<<END_OF_MESSAGE
	
		===========================================================================
		Please note, some of the operations in this upgrade are time-consuming
		(especially if your installation has a long history).  
		It is recommended that you run this upgrade in a quiet period, and
		(ideally) with CQPweb in "switched-off" mode if it is accessible to 
		users other than you.
		===========================================================================
	
	
	END_OF_MESSAGE;
	
	if (!ask_boolean_question("Do you wish to continue running the upgrade now?"))
	{
		echo "OK, we'll leave the database at version 3.2.36.\n\n";
		exit;
	}
	
	/*
	 * This upgrade imposes across-the-board standardisationn of column-level charset / collation,
	 * allowing the utf8mb3 -> utf8mb4 conversion to be done reasonbly mechanistically.
	 * While we're at it, some other datatype cleanup has been imposed.
	 */
	
	/* before implementing qmode as an SQL enum type, check that all existing values are valid. */
	$qmode_enums = ['saved_queries'=>'query_mode', 'query_history'=>'query_mode'];
	$qmode_vals = ['cqp', 'sq_case', 'sq_nocase', 'uploaded'];
	foreach ($qmode_enums as $t => $col)
	{
		$any_bad = false;
		foreach(list_sql_values("select distinct(`$col`) from `$t`") as $v)
			if (!in_array($v, $qmode_vals))
			{
				echo "Bad value for $col in $t: $v\n";
				$any_bad = true;
			}
		if ($any_bad)
		{
			echo "\nPossible values for query mode are:    cqp    sq_case    sq_nocase    uploaded\n\n"
				, "Due to the presence of bad query-mode values in the present table ($t),\n"
				, "the database cannot be upgraded at present. Please check your database,\n"
				, "correct any erroneous values, and try again.\n\n ";
			exit;
		}
	}
	
	/* everything is OK, so go go with the enums! */
	foreach ($qmode_enums as $t => $col)
		do_sql_query("alter table `$t` modify column `$col` enum ('cqp', 'sq_case', 'sq_nocase', 'uploaded', 'operation') CHARSET ascii COLLATE ascii_bin NOT NULL");
		
	
	/* get the timestamp zero value (requires switching to UTC) */
	do_sql_query("set time_zone = '+00:00'");
	$timestamp_zero = get_sql_value("select FROM_UNIXTIME(1)"); /* 1970-01-01 00:00:01; "timestamp" cols can't be 0, minimum is 1. */ 
	

	/* system messages may or may not not have a primary key */
	if (0 < mysqli_num_rows(do_sql_query("show indexes from system_messages where Key_name = 'PRIMARY'")))
		do_sql_query('alter table system_messages drop primary key');
	
	/* now, on to this version's more generic changes. */

		
	$sql = array(

			/*
			 * This upgrade imposes across-the-board standardisationn of column-level charset / collation,
			 * allowing the utf8mb3 -> utf8mb4 conversion to be done reasonably mechanistically.
			 * While we're at it, other datatype cleanup has been imposed.
			 */
			'alter table `annotation_mapping_tables` modify column `handle` varchar(255) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `annotation_mapping_tables` modify column `name` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `annotation_mapping_tables` modify column `mappings` text CHARSET utf8 COLLATE utf8_bin',
			
			'alter table `annotation_metadata` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `annotation_metadata` modify column `handle` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `annotation_metadata` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `annotation_metadata` modify column `tagset` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `annotation_metadata` modify column `external_url` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',

			'alter table `annotation_template_info` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `annotation_template_info` modify column `primary_annotation` varchar(20) CHARSET ascii COLLATE ascii_bin default NULL',

			'alter table `annotation_template_content` modify column `handle`  varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `annotation_template_content` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `annotation_template_content` modify column `tagset` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `annotation_template_content` modify column `external_url` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `annotation_template_content` modify column `order_in_template` smallint unsigned NOT NULL default 0',

			'alter table `corpus_alignments` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin',
			'alter table `corpus_alignments` modify column `target` varchar(20) CHARSET ascii COLLATE ascii_bin',
			
			'alter table `corpus_categories` modify column `label` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',

			/* corpus_info is a big un. Let's deal with the integers first. */	
			'alter table `corpus_info` modify column `size_tokens` bigint unsigned NOT NULL default 0',
			'alter table `corpus_info` modify column `size_types` bigint unsigned NOT NULL default 0',
			'alter table `corpus_info` modify column `size_texts` int unsigned NOT NULL default 0',
			'alter table `corpus_info` modify column `conc_scope` smallint unsigned NOT NULL default 12 ',
			'alter table `corpus_info` modify column `initial_extended_context` smallint unsigned NOT NULL default 100',
			'alter table `corpus_info` modify column `max_extended_context` smallint unsigned NOT NULL default 1100 ',
			/* and now on to the strings ... first, handles. */
			'alter table `corpus_info` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `corpus_info` modify column `cqp_name` varchar(255) CHARSET ascii COLLATE ascii_bin NOT NULL default ""',
			'alter table `corpus_info` modify column `owner` varchar(64) CHARSET ascii COLLATE ascii_bin default NULL',
			'alter table `corpus_info` modify column `primary_classification_field` varchar(64) CHARSET ascii COLLATE ascii_bin default NULL',
			'alter table `corpus_info` modify column `primary_annotation` varchar(20) CHARSET ascii COLLATE ascii_bin default NULL',
			'alter table `corpus_info` modify column `secondary_annotation` varchar(20) CHARSET ascii COLLATE ascii_bin default NULL',
			'alter table `corpus_info` modify column `tertiary_annotation` varchar(20) CHARSET ascii COLLATE ascii_bin default NULL',
			'alter table `corpus_info` modify column `combo_annotation` varchar(20) CHARSET ascii COLLATE ascii_bin default NULL',
			'alter table `corpus_info` modify column `tertiary_annotation_tablehandle` varchar(255) CHARSET ascii COLLATE ascii_bin default NULL',
			'alter table `corpus_info` modify column `alt_context_word_att` varchar(20) CHARSET ascii COLLATE ascii_bin default NULL',
			'alter table `corpus_info` modify column `conc_s_attribute` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL default ""',
			'alter table `corpus_info` modify column `visualise_position_label_attribute` varchar(64) CHARSET ascii COLLATE ascii_bin default NULL',
			'alter table `corpus_info` modify column `visualise_translate_s_att` varchar(64) CHARSET ascii COLLATE ascii_bin default NULL',
			'alter table `corpus_info` modify column `visualise_gloss_annotation` varchar(20) CHARSET ascii COLLATE ascii_bin default NULL',
			/* binary-collate data strings */
			'alter table `corpus_info` modify column `css_path` varchar(255) CHARSET utf8 COLLATE utf8_bin DEFAULT "../css/CQPweb-blue.css"',
			'alter table `corpus_info` modify column `visualise_conc_extra_js` varchar(255) CHARSET utf8 COLLATE utf8_bin default ""',
			'alter table `corpus_info` modify column `visualise_context_extra_js` varchar(255) CHARSET utf8 COLLATE utf8_bin default ""',
			'alter table `corpus_info` modify column `visualise_conc_extra_css` varchar(255) CHARSET utf8 COLLATE utf8_bin default ""',
			'alter table `corpus_info` modify column `visualise_context_extra_css` varchar(255) CHARSET utf8 COLLATE utf8_bin default ""',
			/* now, descriptions/etc. */
			'alter table `corpus_info` modify column `external_url` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `corpus_info` modify column `title` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `corpus_info` modify column `public_freqlist_desc` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default "" ',
			'alter table `corpus_info` modify column `indexing_notes` text CHARSET utf8 COLLATE utf8_general_ci',
			'alter table `corpus_info` modify column `access_statement` text CHARSET utf8 COLLATE utf8_general_ci',
			
			'alter table `corpus_metadata_variable` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `corpus_metadata_variable` modify column `attribute` text CHARSET utf8 COLLATE utf8_general_ci NOT NULL',
			'alter table `corpus_metadata_variable` modify column `value` text CHARSET utf8 COLLATE utf8_general_ci',
			
			'alter table `idlink_fields` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL ',
			'alter table `idlink_fields` modify column `att_handle` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `idlink_fields` modify column `handle` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `idlink_fields` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `idlink_fields` modify column `datatype` tinyint(2) NOT NULL default 0',
			
			'alter table `idlink_values` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `idlink_values` modify column `att_handle` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `idlink_values` modify column `field_handle` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `idlink_values` modify column `handle`  varchar(200) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `idlink_values` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `idlink_values` modify column `category_n_items` int unsigned NOT NULL default 0',
			'alter table `idlink_values` modify column `category_n_tokens` bigint unsigned NOT NULL default 0',
			
			'alter table `lgcurve_info` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL ',
			'alter table `lgcurve_info` modify column `annotation` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL ',
			'alter table `lgcurve_info` modify column `interval_width` smallint unsigned NOT NULL default 0',
			'alter table `lgcurve_info` modify column `create_time` int unsigned NOT NULL default 0',
			'alter table `lgcurve_info` modify column `create_duration` int unsigned NOT NULL default 0',
			'alter table `lgcurve_info` modify column `n_datapoints` int unsigned NOT NULL default 0',
			'alter table `lgcurve_info` add unique key(`corpus`, `annotation`, `interval_width`)',

			'alter table `lgcurve_datapoints` modify column `tokens` bigint unsigned NOT NULL default 0',
			'alter table `lgcurve_datapoints` modify column `types_so_far` bigint unsigned NOT NULL default 0',

			'alter table `metadata_template_info` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `metadata_template_info` modify column `primary_classification` varchar(64) CHARSET ascii COLLATE ascii_bin default NULL',

			'alter table `metadata_template_content` modify column `order_in_template` smallint unsigned NOT NULL default 0',
			'alter table `metadata_template_content` modify column `handle` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `metadata_template_content` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `metadata_template_content` modify column `datatype` tinyint(2) NOT NULL default 2',
			
			'alter table `plugin_registry` modify column `class` varchar(255) CHARSET utf8 COLLATE utf8_bin default ""',
			'alter table `plugin_registry` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `plugin_registry` modify column `extra` text CHARSET utf8 COLLATE utf8_bin',
			
			'alter table `query_history` modify column `user` varchar(64) CHARSET ascii COLLATE ascii_bin default NULL',
			'alter table `query_history` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin default NULL',
			'alter table `query_history` modify column `cqp_query` text CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `query_history` modify column `query_scope` text CHARSET utf8 COLLATE utf8_bin',
			'alter table `query_history` modify column `simple_query` text CHARSET utf8 COLLATE utf8_bin',
			/* next few lines might take a LOOOONG while */
			'alter table `query_history` drop key `corpus`',
			'alter table `query_history` drop key `user`',
			'alter table `query_history` add column `id` bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST',
			'alter table `query_history` drop column `instance_name`',
			'alter table `query_history` add key(`user`,`corpus`)',
			'optimize NO_WRITE_TO_BINLOG table `query_history`', 

			'alter table `saved_catqueries` add column `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST',
			'alter table `saved_catqueries` modify column `catquery_name` varchar(150) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_catqueries` modify column `user` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL ',
			'alter table `saved_catqueries` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_catqueries` modify column `dbname` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_catqueries` modify column `category_list` text CHARSET ascii COLLATE ascii_bin ',

			'alter table `saved_dbs` modify column `dbname` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_dbs` modify column `user` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_dbs` modify column `create_time` int unsigned NOT NULL default 0',
			'alter table `saved_dbs` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_dbs` modify column `db_type` varchar(15) CHARSET ascii COLLATE ascii_bin default NULL',
			'alter table `saved_dbs` modify column `colloc_atts` varchar(1024) CHARSET ascii COLLATE ascii_bin NOT NULL default ""',
			'alter table `saved_dbs` modify column `colloc_range` smallint NOT NULL default 0',
			'alter table `saved_dbs` modify column `sort_position` smallint NOT NULL default 0',
			'alter table `saved_dbs` modify column `db_size` bigint unsigned NOT NULL default 0',

			'alter table `saved_freqtables` modify column `freqtable_name` varchar(43) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_freqtables` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_freqtables` modify column `user` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_freqtables` modify column `create_time` int unsigned NOT NULL default 0',
			'alter table `saved_freqtables` modify column `ft_size` bigint unsigned NOT NULL default 0',
			'alter table `saved_freqtables` modify column `public` tinyint(1) NOT NULL default 0',

			'alter table `saved_matrix_info` modify column `id` int unsigned NOT NULL AUTO_INCREMENT',
			'alter table `saved_matrix_info` modify column `savename` varchar(200) CHARSET ascii COLLATE ascii_bin NOT NULL ',
			'alter table `saved_matrix_info` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_matrix_info` modify column `subcorpus` varchar(200) CHARSET ascii COLLATE ascii_bin NOT NULL ',
			'alter table `saved_matrix_info` modify column `unit` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL ',
			'alter table `saved_matrix_info` modify column `user` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_matrix_info` modify column `create_time` int unsigned NOT NULL default 0',

			'alter table `saved_matrix_features` modify column `label` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `saved_matrix_features` modify column `source_info` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',

			'alter table `saved_queries` modify column `query_name`              varchar(150) CHARSET ascii COLLATE ascii_bin NOT NULL ',
			'alter table `saved_queries` modify column `user`                    varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_queries` modify column `corpus`                  varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_queries` modify column `simple_query`            text CHARSET utf8 COLLATE utf8_bin',
			'alter table `saved_queries` modify column `cqp_query`               text CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `saved_queries` modify column `query_scope`             text CHARSET utf8 COLLATE utf8_bin',
			'alter table `saved_queries` modify column `postprocess`             text CHARSET utf8 COLLATE utf8_bin',
			'alter table `saved_queries` modify column `time_of_query`           int unsigned NOT NULL default 0',
			'alter table `saved_queries` modify column `hits`                    bigint unsigned NOT NULL default 0',
			'alter table `saved_queries` modify column `hits_left`               text CHARSET ascii COLLATE ascii_bin ',
			'alter table `saved_queries` modify column `hit_texts`               int unsigned NOT NULL default 0',
			'alter table `saved_queries` modify column `file_size`               bigint unsigned NOT NULL default 0',
			'alter table `saved_queries` modify column `saved`                   tinyint(2) unsigned NOT NULL default 0',
			'alter table `saved_queries` modify column `save_name`               varchar(200) CHARSET ascii COLLATE ascii_bin NOT NULL ',
			
			'alter table `saved_restrictions` modify column `cache_time` int unsigned NOT NULL default 0',
			'alter table `saved_restrictions` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_restrictions` modify column `n_tokens` bigint unsigned NOT NULL default 0',
			'alter table `saved_restrictions` modify column `n_items` int unsigned NOT NULL default 0',
			
			'alter table `saved_subcorpora` modify column `name` varchar(200) CHARSET ascii COLLATE ascii_bin NOT NULL ',
			'alter table `saved_subcorpora` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_subcorpora` modify column `user` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `saved_subcorpora` modify column `n_items` int unsigned NOT NULL default 0',
			'alter table `saved_subcorpora` modify column `n_tokens` bigint unsigned NOT NULL default 0',
			
			'alter table `system_info` modify column `setting_name` varchar(255) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `system_info` modify column `value` varchar(255) CHARSET utf8 COLLATE utf8_bin default ""',

			'delete from `system_longvalues`', /* just in case */
			'alter table `system_longvalues` drop primary key',
			'alter table `system_longvalues` modify column `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST',
			'alter table `system_longvalues` change column `timestamp` `date_of_storing` timestamp NOT NULL default CURRENT_TIMESTAMP on update CURRENT_TIMESTAMP',
			'alter table `system_longvalues` modify column `value` longtext CHARSET utf8 COLLATE utf8_bin NOT NULL',

			'alter table `system_messages` add column `id` int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST',
			'alter table `system_messages` change column `timestamp` `date_of_posting` timestamp NOT NULL default CURRENT_TIMESTAMP on update CURRENT_TIMESTAMP',
			'alter table `system_messages` modify column `header` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `system_messages` modify column `content` text CHARSET utf8 COLLATE utf8_general_ci',
			'alter table `system_messages` modify column `fromto` varchar(255) CHARSET utf8 COLLATE utf8_bin default ""',

			'alter table `system_processes` modify column `dbname` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `system_processes` modify column `process_type` varchar(15) CHARSET ascii COLLATE ascii_bin',
			'alter table `system_processes` modify column `process_id`  varchar(15) CHARSET ascii COLLATE ascii_bin',
			'alter table `system_processes` modify column `begin_time` int unsigned NOT NULL default 0',

			'alter table `text_metadata_fields` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `text_metadata_fields` modify column `handle` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `text_metadata_fields` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `text_metadata_fields` modify column `datatype` tinyint(2) NOT NULL default 2',

			'alter table `text_metadata_values` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `text_metadata_values` modify column `field_handle` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `text_metadata_values` modify column `handle` varchar(200) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `text_metadata_values` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `text_metadata_values` modify column `category_num_files` bigint unsigned NOT NULL default 0',
			'alter table `text_metadata_values` modify column `category_num_words` bigint unsigned NOT NULL default 0',
			
			'alter table `user_captchas` modify column `captcha` char(6) CHARSET ascii COLLATE ascii_bin',
			'alter table `user_captchas` modify column `expiry_time` int unsigned NOT NULL default 0',

			'alter table `user_colleague_grants` modify column `comment` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',

			'alter table `user_colleague_links` modify column `status` tinyint(2) unsigned NOT NULL default 0',

			'alter table `user_cookie_tokens` modify column `token` char(64) CHARSET ascii COLLATE ascii_bin NOT NULL default ""',

			/* user_grants_to_users, user_grants_to_groups: nothing to do. */

			'alter table `user_groups` modify column `group_name` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `user_groups` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `user_groups` modify column `autojoin_regex` text CHARSET utf8 COLLATE utf8_bin',
			'alter table `user_groups` add unique key (`group_name`)',
			
			'alter table `user_info` modify column `username`                   varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `user_info` modify column `realname`                   varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `user_info` modify column `email`                      varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `user_info` modify column `affiliation`                varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `user_info` modify column `passhash`                   char(61) CHARSET ascii COLLATE ascii_bin default ""',
			'alter table `user_info` modify column `country`                    char(2) CHARSET ascii COLLATE ascii_bin default "00"',
			'alter table `user_info` modify column `verify_key`                 varchar(32) CHARSET ascii COLLATE ascii_bin default NULL',
			'alter table `user_info` modify column `acct_status`                tinyint(2) unsigned NOT NULL default 0',
			'update      `user_info` set `linefeed` = "au"    where `linefeed` NOT IN("au", "a", "d", "da") ',
			'alter table `user_info` modify column `linefeed`                   enum ("au", "a", "d", "da") ',
			'alter table `user_info` modify column `acct_create_time`           timestamp NOT NULL default "'.$timestamp_zero.'"',
			'alter table `user_info` modify column `last_seen_time`             timestamp NOT NULL default CURRENT_TIMESTAMP',
			'alter table `user_info` modify column `conc_kwicview`              tinyint(1) NOT NULL default 1',
			'alter table `user_info` modify column `conc_corpus_order`          tinyint(1) NOT NULL default 1',
			'alter table `user_info` modify column `cqp_syntax`                 tinyint(1) NOT NULL default 0',
			'alter table `user_info` modify column `context_with_tags`          tinyint(1) NOT NULL default 0',
			'alter table `user_info` modify column `use_tooltips`               tinyint(1) NOT NULL default 1',
			'alter table `user_info` modify column `thin_default_reproducible`  tinyint(1) NOT NULL default 1',
			'alter table `user_info` modify column `freqlist_altstyle`          tinyint(1) NOT NULL default 0',
			'alter table `user_info` modify column `coll_statistic`             tinyint(2)  unsigned NOT NULL default 0',
			'alter table `user_info` modify column `coll_freqtogether`          smallint unsigned NOT NULL default 0 ',
			'alter table `user_info` modify column `coll_freqtogether`          smallint unsigned NOT NULL default 0 ',
			'alter table `user_info` modify column `coll_from`                  tinyint NOT NULL default 0 ',
			'alter table `user_info` modify column `coll_to`                    tinyint NOT NULL default 0 ',
			'optimize NO_WRITE_TO_BINLOG table `user_info`', 
			
			'alter table `user_installer_processes` modify column `status` tinyint(2) unsigned NOT NULL default 0',
			'alter table `user_installer_processes` modify column `error_message` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',

			'alter table `user_macros` modify column `user` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `user_macros` modify column `macro_name` varchar(255) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `user_macros` modify column `macro_num_args` smallint unsigned default 0',
			'alter table `user_macros` modify column `macro_body` text CHARSET utf8 COLLATE utf8_bin',
			'alter table `user_macros` add key(`user`)',

			/* user_memberships: nothing to do. */

			'alter table `user_privilege_info` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `user_privilege_info` modify column `type` tinyint(2) unsigned NOT NULL default 0',
			'alter table `user_privilege_info` modify column `scope` text CHARSET utf8 COLLATE utf8_bin',

			'alter table `xml_metadata` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `xml_metadata` modify column `handle` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `xml_metadata` modify column `att_family` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `xml_metadata` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			
			'alter table `xml_metadata_values` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `xml_metadata_values` modify column `att_handle` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `xml_metadata_values` modify column `handle` varchar(200) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `xml_metadata_values` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			'alter table `xml_metadata_values` modify column `category_num_words` bigint unsigned NOT NULL default 0',
			'alter table `xml_metadata_values` modify column `category_num_segments` int unsigned NOT NULL default 0',
			
			'alter table `xml_template_info` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ""',
			
			'alter table `xml_template_content` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default "" ',
			'alter table `xml_template_content` modify column `handle` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `xml_template_content` modify column `att_family` varchar(64) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `xml_template_content` modify column `order_in_template` smallint unsigned NOT NULL default 0',

			'alter table `xml_visualisations` modify column `corpus` varchar(20) CHARSET ascii COLLATE ascii_bin NOT NULL',
			'alter table `xml_visualisations` modify column `element` varchar(70) CHARSET ascii COLLATE ascii_bin NOT NULL default ""',
			'alter table `xml_visualisations` modify column `conditional_on` text CHARSET utf8 COLLATE utf8_bin',
			'alter table `xml_visualisations` modify column `html` text CHARSET utf8 COLLATE utf8_bin',

			'DROP TABLE IF EXISTS `catdesc_template_info`',
			"CREATE TABLE `catdesc_template_info` (
				`id`                         int unsigned NOT NULL AUTO_INCREMENT,
				`description`                varchar(255) CHARSET utf8 COLLATE utf8_general_ci default '',
			primary key (`id`)
			) ENGINE=InnoDB ",
			
			'DROP TABLE IF EXISTS `catdesc_template_content`',
			"CREATE TABLE `catdesc_template_content` (
				`template_id`                int unsigned NOT NULL,
				`order_in_template`          smallint unsigned NOT NULL default 0,
				`handle`                     varchar(200) CHARSET ascii COLLATE ascii_bin NOT NULL,
				`description`                varchar(255) CHARSET utf8 COLLATE utf8_general_ci default ''
			) ENGINE=InnoDB "

	);
	
	foreach ($sql as $q)
		if (false === do_sql_query($q, false))
			echo "UPGRADE STATEMENT NOT SUCCESSFUL: $q\n";

	upgrade_db_version_note('3.2.37');
}


/* 3.2.35->3.2.36 */
function upgrade_3_2_35()
{
	$sql = array(
		"CREATE TABLE `embedded_pages` (
			`id`                         int unsigned NOT NULL AUTO_INCREMENT,
			`title`                      varchar(255) CHARSET utf8 COLLATE utf8_general_ci default '',
			`file_path`                  varchar(255) CHARSET utf8 COLLATE utf8_general_ci default '',
			primary key(`id`)
		) ENGINE=InnoDB  "
	);
	
	foreach ($sql as $q)
		do_sql_query($q);

	upgrade_db_version_note('3.2.36');
}



/* 3.2.34->3.2.35 */
function upgrade_3_2_34()
{
	/* I forgot to do this on an earlier cleanup. */
	$ix = get_sql_object("show index from lgcurve_datapoints");
	if ($ix->Key_name == 'clocurve_id')
	{
		do_sql_query("alter table `lgcurve_datapoints` drop index `clocurve_id`, add index (`lgcurve_id`)");
		do_sql_query("analyze NO_WRITE_TO_BINLOG table `lgcurve_datapoints`");
	}
	do_sql_query("alter table `user_info` add column `password_locked` tinyint(1) NOT NULL default 0 after `expiry_time`");
	upgrade_db_version_note('3.2.35');
}


/* 3.2.31->3.2.32 */
function upgrade_3_2_31()
{
	$sql = array(

			/* before any actual needed upgrades: we backtrack and make sure to adjust the collate on any columns 
			 * where we changed the default table collation. I didn't realise this was needed at the time... shame on me. */

			'alter table `annotation_metadata` modify column `corpus` varchar(20) CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `annotation_metadata` modify column `handle` varchar(20) CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `annotation_metadata` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `annotation_metadata` modify column `tagset` varchar(255) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `annotation_metadata` modify column `external_url` varchar(255) CHARSET utf8 COLLATE utf8_bin default NULL',
			
			'alter table `annotation_template_info` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `annotation_template_info` modify column `primary_annotation` varchar(20) CHARSET utf8 COLLATE utf8_bin default NULL',
			
			'alter table `annotation_template_content` modify column `handle` varchar(20) CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `annotation_template_content` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `annotation_template_content` modify column `tagset` varchar(255) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `annotation_template_content` modify column `external_url` varchar(255) CHARSET utf8 COLLATE utf8_bin default NULL',
			
			'alter table `corpus_metadata_variable` modify column `corpus` varchar(20) CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `corpus_metadata_variable` modify column `attribute` text CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `corpus_metadata_variable` modify column `value` text CHARSET utf8 COLLATE utf8_bin',
			'alter table `query_history` modify column `instance_name` varchar(31) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `query_history` modify column `user` varchar(64) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `query_history` modify column `corpus` varchar(20) CHARSET utf8 COLLATE utf8_bin NOT NULL default ""',
			'alter table `query_history` modify column `cqp_query` text CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `query_history` modify column `query_scope` text CHARSET utf8 COLLATE utf8_bin',
			'alter table `query_history` modify column `simple_query` text CHARSET utf8 COLLATE utf8_bin',
			'alter table `query_history` modify column `query_mode` varchar(12) CHARSET utf8 COLLATE utf8_bin default NULL',
			
			'alter table `saved_dbs` modify column `dbname` varchar(200) CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `saved_dbs` modify column `user` varchar(64) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `saved_dbs` modify column `cqp_query` text CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `saved_dbs` modify column `query_scope` text CHARSET utf8 COLLATE utf8_bin',
			'alter table `saved_dbs` modify column `postprocess` text CHARSET utf8 COLLATE utf8_bin',
			'alter table `saved_dbs` modify column `corpus` varchar (20) CHARSET utf8 COLLATE utf8_bin NOT NULL default ""',
			'alter table `saved_dbs` modify column `db_type` varchar(15) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `saved_dbs` modify column `colloc_atts` varchar(200) CHARSET utf8 COLLATE utf8_bin default ""',
			
			'alter table `saved_freqtables` modify column `freqtable_name` varchar(150) CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `saved_freqtables` modify column `corpus` varchar(20) CHARSET utf8 COLLATE utf8_bin NOT NULL default ""',
			'alter table `saved_freqtables` modify column `user` varchar(64) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `saved_freqtables` modify column `query_scope` text CHARSET utf8 COLLATE utf8_bin',
			
			'alter table `saved_subcorpora` modify column `name` varchar(200) CHARSET utf8 COLLATE utf8_bin NOT NULL default ""',
			'alter table `saved_subcorpora` modify column `corpus` varchar(20) CHARSET utf8 COLLATE utf8_bin NOT NULL default ""',
			'alter table `saved_subcorpora` modify column `user` varchar(64) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `saved_subcorpora` modify column `content` mediumtext CHARSET utf8 COLLATE utf8_bin',
			
			'alter table `system_processes` modify column `dbname` varchar(200) CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `system_processes` modify column `process_type` varchar(15)CHARSET utf8 COLLATE utf8_bin default NULL ',
			'alter table `system_processes` modify column `process_id` varchar(15) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `text_metadata_fields` modify column `corpus` varchar(20) CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `text_metadata_fields` modify column `handle` varchar(64) CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `text_metadata_fields` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `text_metadata_values` modify column `corpus` varchar(20) CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `text_metadata_values` modify column `field_handle` varchar(64) CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `text_metadata_values` modify column `handle` varchar(200) CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `text_metadata_values` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_bin default NULL',

			'alter table `user_info` modify column `username` varchar(64) CHARSET utf8 COLLATE utf8_bin NOT NULL',
			'alter table `user_info` modify column `country` char(2) CHARSET utf8 COLLATE utf8_bin default "00"',
			'alter table `user_info` modify column `passhash` char(61) CHARSET utf8 COLLATE utf8_bin',
			'alter table `user_info` modify column `verify_key` varchar(32) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `user_info` modify column `linefeed` char(2) CHARSET utf8 COLLATE utf8_bin default NULL',
			'alter table `user_privilege_info` modify column `description` varchar(255) CHARSET utf8 COLLATE utf8_bin default ""',
			'alter table `user_privilege_info` modify column `scope` text CHARSET utf8 COLLATE utf8_bin'

		/* end collation fixes. */
	);

	foreach($sql as $q)
		do_sql_query($q);


	/* NB. We change the default collocation stat. in this version IFF it is not overridden by admin. */
	/* the config file is already included so we can look and see if there is a variable override. */
	if (!isset($GLOBALS['default_colloc_calc_stat']))
		do_sql_query('update user_info set coll_statistic = 8 where coll_statistic = 6');
	/* overwhelming majority of users who have NOT changed the default are not especially fond of LL... */

	$sql = array(
			'alter table `corpus_info` alter `css_path` set default "../css/CQPweb-blue.css"',
			'update `corpus_info` set `css_path` = "../css/CQPweb-navy.css" where `css_path` = "../css/CQPweb-darkblue.css"',
			'update `corpus_info` set `css_path` = "../css/CQPweb-blue.css" where `css_path` = "../css/CQPweb.css"',
			'alter table `corpus_info` add column `sttr_1kw` float DEFAULT 0.0 after `size_bytes_freq`',
			'create table IF NOT EXISTS `user_colleague_links`  (
				`from_id` int unsigned NOT NULL, `to_id` int unsigned NOT NULL, `status` tinyint default 0 
				) ENGINE=InnoDB CHARSET ascii COLLATE ascii_bin',
			'create table IF NOT EXISTS `user_colleague_grants` (
				`corpus_id` int unsigned NOT NULL, `grantee_id` int unsigned NOT NULL, `comment` varchar(255) NOT NULL DEFAULT "", key(`grantee_id`) 
				) ENGINE=InnoDB CHARSET utf8 COLLATE utf8_bin',
			'alter table `corpus_info` drop column `is_user_corpus`',
			'alter table `corpus_info` add column `owner` varchar(64) DEFAULT NULL after `cwb_external`',
			'create table IF NOT EXISTS `plugin_registry` (
				`id` int unsigned NOT NULL AUTO_INCREMENT,
				`class` varchar(255) default NULL,
				`type` tinyint unsigned NOT NULL DEFAULT 0,
				`description` varchar(255) default "",
				`extra` text,
				PRIMARY KEY (`id`)
			) ENGINE=InnoDB CHARSET utf8 COLLATE utf8_bin',
			'create table IF NOT EXISTS `user_installer_processes` (
				`id` int unsigned NOT NULL AUTO_INCREMENT,
				`corpus_id` int unsigned NOT NULL,
				`user_id` int unsigned NOT NULL,
				`plugin_reg_id` int unsigned NOT NULL,
				`php_pid` int unsigned NOT NULL,
				`status` smallint NOT NULL,
				`last_status_change` timestamp NOT NULL default CURRENT_TIMESTAMP on update CURRENT_TIMESTAMP,
				`error_message` varchar(255) DEFAULT "",
				primary key (`id`)
			) ENGINE=InnoDB CHARSET utf8 COLLATE utf8_unicode_ci',
			'alter table `corpus_info` ADD COLUMN `language` char(3) CHARSET ascii COLLATE ascii_bin NOT NULL DEFAULT "und" after `cwb_external`',
			'alter table `corpus_info` MODIFY COLUMN `id` int unsigned NOT NULL AUTO_INCREMENT',
			'alter table `corpus_categories` MODIFY COLUMN `id` int unsigned NOT NULL AUTO_INCREMENT',
			'alter table `saved_matrix_info` MODIFY COLUMN `id` int unsigned NOT NULL AUTO_INCREMENT',
			'alter table `saved_matrix_features` MODIFY COLUMN `id` int unsigned NOT NULL AUTO_INCREMENT',
			'alter table `user_groups` MODIFY COLUMN `id` int unsigned NOT NULL AUTO_INCREMENT',
			'alter table `user_info` MODIFY COLUMN `id` int unsigned NOT NULL AUTO_INCREMENT',
			'alter table `user_macros` MODIFY COLUMN `id` int unsigned NOT NULL AUTO_INCREMENT',
			'alter table `user_privilege_info` MODIFY COLUMN `id` int unsigned NOT NULL AUTO_INCREMENT',
			'alter table `xml_metadata` MODIFY COLUMN `id` int unsigned NOT NULL AUTO_INCREMENT',
			'alter table `xml_visualisations` MODIFY COLUMN `id` int unsigned NOT NULL AUTO_INCREMENT',
			'alter table `saved_matrix_features` MODIFY COLUMN `matrix_id` int unsigned NOT NULL',
			'alter table `user_memberships` MODIFY COLUMN `user_id` int unsigned NOT NULL',
			'alter table `user_memberships` MODIFY COLUMN `group_id` int unsigned NOT NULL',
			'alter table `user_cookie_tokens` MODIFY COLUMN `user_id` int unsigned NOT NULL',
			'alter table `user_grants_to_users` MODIFY COLUMN `user_id` int unsigned NOT NULL',
			'alter table `user_grants_to_users` MODIFY COLUMN `privilege_id` int unsigned NOT NULL',
			'alter table `user_grants_to_groups` MODIFY COLUMN `group_id` int unsigned NOT NULL',
			'alter table `user_grants_to_groups` MODIFY COLUMN `privilege_id` int unsigned NOT NULL'
	);
	
	foreach ($sql as $q)
		do_sql_query($q);
	
	upgrade_db_version_note('3.2.32');
	
	echo <<<END_OF_NOTE
	
	IMPORTANT NOTE: this upgrade has added the STTR statistic to the database.

	You should run the following command in order to add the STTR to your existing corpora:

		   php execute-cli.php update_all_missing_sttr

	Be aware this can take a LONG time to run!

	The STTR for *new* corpora will be calculated at corpus-installation time.
 
END_OF_NOTE;
}






/* 3.2.26->3.2.27 */
function upgrade_3_2_26()
{
	$sql = array(
			'alter table saved_dbs add index (`corpus`)',
			'alter table `user_info` add column `freqlist_altstyle` tinyint default 0 after `max_dbsize`',
			'alter table `xml_visualisations` add column `is_template` tinyint(1) NOT NULL default 0 after `html`',
			'rename table `clocurve_info` to `lgcurve_info`',
			'rename table `clocurve_datapoints` to `lgcurve_datapoints`',
			'alter table `lgcurve_datapoints` change column `clocurve_id` `lgcurve_id` int unsigned NOT NULL',
	);
	
	foreach ($sql as $q)
		do_sql_query($q);

	upgrade_db_version_note('3.2.27');
}

/* 3.2.24->3.2.25 */
function upgrade_3_2_24()
{
	$sql = array(
			'alter table `system_longvalues` modify column `value` longtext NOT NULL',
			'create table IF NOT EXISTS `clocurve_info` (
					`id` int unsigned NOT NULL AUTO_INCREMENT,
					`corpus` varchar(20) NOT NULL,
					`annotation` varchar(20) NOT NULL,
					`interval_width` int unsigned NOT NULL,
					`create_time` int default NULL,
					`create_duration` int unsigned default NULL,
					`n_datapoints` int unsigned,
					PRIMARY KEY (`id`)
				) ENGINE=InnoDB CHARSET utf8 COLLATE utf8_bin',
			'create table IF NOT EXISTS `clocurve_datapoints` (
					`clocurve_id` int unsigned NOT NULL,
					`tokens` bigint unsigned NOT NULL,
					`types_so_far` bigint unsigned NOT NULL,
					KEY (`clocurve_id`)
				) ENGINE=InnoDB CHARSET utf8 COLLATE utf8_bin',
	);
	
	foreach ($sql as $q)
		do_sql_query($q);
	
	/* a special one: only if no CQP privilege not set up already. */
	$sym = PRIVILEGE_TYPE_CQP_BINARY_FILE;
	if (1 > mysqli_num_rows(do_sql_query("select * from user_privilege_info where type = $sym ")))
		do_sql_query("insert into `user_privilege_info` (description, type, scope) VALUES ('CQP binary file access privilege',$sym,'')");
	
	upgrade_db_version_note('3.2.25');
}

/* 3.2.23->3.2.24 */
function upgrade_3_2_23()
{
	/* NOTE:
	 * This is a dummy. It does nothing. The reason it is here is that it was present as a placeholder for a long while,
	 * while I was waiting to add database changes that, in the end, I held over to 3.2.25; and users may have picked it up
	 * from the svn repo in that period. I am therefore not jumping a version here because of the faint possiblity I might
	 * break the upgrade path for some users. 
	 */
	upgrade_db_version_note('3.2.24');
}




/* 3.2.21->3.2.22 */
function upgrade_3_2_21()
{
	$sql = array(
			'create table IF NOT EXISTS `corpus_alignments` (`corpus` varchar(20) NOT NULL,`target` varchar(20) NOT NULL) ENGINE=InnoDB CHARSET utf8 COLLATE utf8_bin',
	);

	foreach ($sql as $q)
		do_sql_query($q);
	
	/* EXTRA ACTION: populate the database table thus created. 
	$result = do_sql_query("select corpus from corpus_info");
	while ($o = mysqli_fetch_object($result))
		system("php execute-cli.php scan_for_corpus_alignments {$o->corpus}");
	 */
	/* commented out because not all system admins will want to do the above; manual explains how to do, er, manually. */
	
	upgrade_db_version_note('3.2.22');
}


/* 3.2.19->3.2.20 */
function upgrade_3_2_19()
{
	$sql = array(
			'alter table `xml_visualisations` add column `in_download` tinyint(1) NOT NULL default 0 after `in_context`',
	);
	foreach ($sql as $q)
		do_sql_query($q);

	upgrade_db_version_note('3.2.20');
}


/* 3.2.17->3.2.18 */
function upgrade_3_2_17()
{
	$sql = array(
			'alter table corpus_info add column `visualise_context_extra_css` varchar(255) default "" after `visualise_position_label_attribute`',
			'alter table corpus_info add column `visualise_conc_extra_css`    varchar(255) default "" after `visualise_position_label_attribute`',
			'alter table corpus_info add column `visualise_context_extra_js`  varchar(255) default "" after `visualise_position_label_attribute`',
			'alter table corpus_info add column `visualise_conc_extra_js`     varchar(255) default "" after `visualise_position_label_attribute`',
			'alter table corpus_info add column `visualise_break_context_on_punc` tinyint(1) NOT NULL default 1 after `visualise_context_extra_css`',
			'drop table if exists `xml_visualisations`', 
			'create table IF NOT EXISTS `xml_visualisations` (
                         `id` int NOT NULL AUTO_INCREMENT,
                         `corpus` varchar(20) NOT NULL default "",
                         `element` varchar(70) NOT NULL default "", 
                         `conditional_on` varchar(1024) NOT NULL default "",
                         `in_concordance` tinyint(1) NOT NULL default 1,
                         `in_context` tinyint(1) NOT NULL default 1,
                         `html` varchar(1024) NOT NULL default "",
                         primary key (`id`),
                         key(`corpus`)
                    ) ENGINE=InnoDB CHARSET utf8 COLLATE utf8_bin',
	);
	foreach ($sql as $q)
		do_sql_query($q);

	upgrade_db_version_note('3.2.18');
}


/* 3.2.14->3.2.15 */
function upgrade_3_2_14()
{
	$sql = array(
			/* first, force log-out everyone. Then drop key. then redefine column. Then re-add key. */
			'delete from user_cookie_tokens',
			'alter table user_cookie_tokens drop key `token`',
			'alter table user_cookie_tokens modify column `token` char(64) NOT NULL DEFAULT ""',
			'alter table user_cookie_tokens add key(`token`, `user_id`)'
	);
	foreach ($sql as $q)
		do_sql_query($q);
	
	upgrade_db_version_note('3.2.15');
	
	echo "\n!!!!!!!!!!!!!!!!!!!!!!!!Important Note: this upgrade forces all users to re-log-in. \n\n";
}


/* 3.2.12->3.2.13 */
function upgrade_3_2_12()
{
	$sql = array(
		'alter table corpus_info add column `size_bytes_index` bigint unsigned NOT NULL DEFAULT 0 after `size_texts`',
		'alter table corpus_info add column `size_bytes_freq`  bigint unsigned NOT NULL DEFAULT 0 after `size_bytes_index`',
	);
	foreach ($sql as $q)
		do_sql_query($q);
	
	/* we need to run the update-function for these two columns for each existing corpus.
	 * However, we don't have the necessary library functions here, or a full environment.
	 * So DELEGATE to execute-cli.php.
	 */
	$result = do_sql_query("select corpus from corpus_info");
	while ($o = mysqli_fetch_object($result))
	{
		echo "Updating index size record for corpus {$o->corpus}\n\t";
		system("php execute-cli.php update_corpus_index_size {$o->corpus}");
		echo "Updating freq table size record for corpus {$o->corpus}\n\t";
		system("php execute-cli.php update_corpus_freqtable_size {$o->corpus}");
	}
	
	upgrade_db_version_note('3.2.13');
}


/* 3.2.9->3.2.10 */
function upgrade_3_2_9()
{
	$sql = array(
		"create table IF NOT EXISTS `saved_restrictions` (
			`id` bigint unsigned NOT NULL AUTO_INCREMENT,
			`cache_time` bigint unsigned NOT NULL default 0,
			`corpus` varchar(20) NOT NULL default '',
			`serialised_restriction` text,
			`n_items` int unsigned,
			`n_tokens` bigint unsigned,
			`data` longblob,
			primary key (`id`),
			key(`corpus`),
			key(`serialised_restriction`(255))
		) ENGINE=InnoDB CHARSET utf8 COLLATE utf8_bin"
	);
	foreach ($sql as $q)
		do_sql_query($q);
	upgrade_db_version_note('3.2.10');
}


/* 3.2.7->3.2.8 */
function upgrade_3_2_7()
{
	$sql = array(
		'create table IF NOT EXISTS `idlink_fields` (
           `corpus` varchar(20) NOT NULL,
           `att_handle` varchar(64) NOT NULL,
           `handle` varchar(64) NOT NULL,
           `description` varchar(255) default NULL,
           `datatype` tinyint(2) NOT NULL default 0, 
           primary key (`corpus`, `att_handle`, `handle`)
         ) ENGINE=InnoDB CHARSET utf8 COLLATE utf8_bin',
		'create table IF NOT EXISTS `idlink_values` (
           `corpus` varchar(20) NOT NULL,
           `att_handle` varchar(64) NOT NULL,
           `field_handle` varchar(64) NOT NULL,
           `handle` varchar(200) NOT NULL,
           `description` varchar(255) default NULL,
           `category_n_items` int unsigned default NULL,
           `category_n_tokens` int unsigned default NULL,
           primary key(`corpus`, `att_handle`, `field_handle`, `handle`)
         ) ENGINE=InnoDB CHARSET utf8 COLLATE utf8_bin'
	);
	foreach ($sql as $q)
		do_sql_query($q);
	upgrade_db_version_note('3.2.8');
}

/* --------------------------------------------------------------------------------------------------------- */

/* 3.2.6->3.2.7 */
function upgrade_3_2_6()
{
	echo "Warning: this upgrade action can take a long time.\nDO NOT interrupt the script; let it run to completion.\n";
	
	/* we have some extra functions for this one */
	require('../bin/v3-2-6-upgrade-utils.inc.php');
	/* replace with the actual funcs if they turn out to be shortish. */
	
	$sql = array(
			'alter table saved_subcorpora change column `numwords` `n_tokens` bigint(21) unsigned default NULL',
			'alter table saved_subcorpora change column `numfiles` `n_items`  int(11) unsigned default NULL',
				/* -------------------------- */
			'alter table saved_subcorpora  add column `content` mediumtext after text_list',
			'alter table query_history     add column `query_scope` text after `subcorpus`',
			'alter table saved_dbs         add column `query_scope` text after `subcorpus`',
			'alter table saved_freqtables  add column `query_scope` text after `subcorpus`',
			'alter table saved_queries     add column `query_scope` text after `subcorpus`',
	);
	foreach ($sql as $q)
		do_sql_query($q);

	/* the translation stage for the new "scope" / "content" columns. */
	
	/* saved_subcorpora  --- is a somewhat different case, because we have the text_list. */
	echo "    .... now updating the database format for the saved_subcorpora table\n";
	$result = do_sql_query("SELECT id, restrictions, text_list from saved_subcorpora");
	while ($o = mysqli_fetch_object($result))
	{
		$content = upgrade326_recode_to_new_subcorpus($o->restrictions, $o->text_list);
		do_sql_query("update saved_subcorpora set content='$content' where id = $o->id");
	}
	
	/* query hist */
	echo "    .... now updating the database format for the query_history table\n";
	do_sql_query('update query_history set query_scope = ""');
	$result = do_sql_query("SELECT instance_name, subcorpus, restrictions, query_scope from query_history");
	while ($o = mysqli_fetch_object($result))
	{
		$scope = upgrade326_recode_pair_to_scope($o->subcorpus, $o->restrictions);
		if ($o->query_scope != $scope)
			do_sql_query("update query_history set query_scope='$scope' where instance_name = '$o->instance_name'");
	}
	
	/* saved_dbs */
	echo "    .... now updating the database format for the saved_dbs table\n";
	$result = do_sql_query("SELECT dbname, subcorpus, restrictions from saved_dbs");
	while ($o = mysqli_fetch_object($result))
	{
		$scope = upgrade326_recode_pair_to_scope($o->subcorpus, $o->restrictions);
		do_sql_query("update saved_dbs set query_scope='$scope' where dbname = '$o->dbname'");
	}
	
	/* saved_queries */
	echo "    .... now updating the database format for the saved_queries table\n";
	$result = do_sql_query("SELECT query_name, subcorpus, restrictions from saved_queries");
	while ($o = mysqli_fetch_object($result))
	{
		$scope = upgrade326_recode_pair_to_scope($o->subcorpus, $o->restrictions);
		do_sql_query("update saved_queries set query_scope='$scope' where query_name = '$o->query_name'");
	}

	/* saved_freqtables */
	echo "    .... now updating the database format for the saved_freqtables table\n";
	$result = do_sql_query("SELECT freqtable_name, subcorpus, restrictions from saved_freqtables");
	while ($o = mysqli_fetch_object($result))
	{
		$scope = upgrade326_recode_pair_to_scope($o->subcorpus, $o->restrictions);
		do_sql_query("update saved_freqtables set query_scope='$scope' where freqtable_name = '$o->freqtable_name'");
	}
	
	/* back to single line database rewrite statements........... */
	
	$sql = array(
			'alter table saved_subcorpora change `restrictions` `_restrictions` text',
			'alter table saved_subcorpora change `text_list` `_text_list` text',
			'alter table query_history change `restrictions` `_restrictions` text',
			'alter table query_history change `subcorpus`    `_subcorpus` varchar(200) NOT NULL default ""',
			'alter table saved_dbs change `restrictions` `_restrictions` text',
			'alter table saved_dbs change `subcorpus`    `_subcorpus` varchar(200) NOT NULL default ""',
			'alter table saved_freqtables change `restrictions` `_restrictions` text',
			'alter table saved_freqtables change `subcorpus`    `_subcorpus` varchar(200) NOT NULL default ""',
			'alter table saved_queries change `restrictions` `_restrictions` text',
			'alter table saved_queries change `subcorpus`    `_subcorpus` varchar(200) NOT NULL default ""',

			'alter table saved_subcorpora drop index `text_list`',
			'alter table saved_freqtables drop index `subcorpus`',
			'alter table saved_freqtables ADD INDEX `query_scope` (`query_scope`(255))',
			'alter table saved_queries drop index `restrictions`',
			'alter table saved_queries drop index `subcorpus`',
			'alter table saved_queries ADD FULLTEXT KEY `query_scope` (`query_scope`)',
	);
	foreach ($sql as $q)
		do_sql_query($q);
	
	upgrade_db_version_note('3.2.7');
}

/* 3.2.5->3.2.6 */
function upgrade_3_2_5()
{
	echo "Warning: this upgrade action can take a long time.\nDO NOT interrupt the script; let it run to completion.\n";
	$sql = array(
			'insert into system_info (setting_name, value) values ("install_date", "Pre ' .  date('Y-m-d') . '") ',
			'insert into system_info (setting_name, value) values ("db_updated", "' .  date('Y-m-d H:i') . '") ',
			'alter table saved_queries modify column `save_name` varchar(200) default NULL',
			'alter table saved_subcorpora add column `id` bigint unsigned NOT NULL AUTO_INCREMENT FIRST, add primary key (`id`)',
			'alter table saved_subcorpora change column `subcorpus_name` `name` varchar(200) NOT NULL default ""',
			'update saved_subcorpora set name = "--last_restrictions" where name = "__last_restrictions"',
			'update saved_subcorpora set text_list    = "" where text_list    IS NULL',
			'update saved_subcorpora set restrictions = "" where restrictions IS NULL',
			'alter table saved_matrix_info modify column `subcorpus` varchar(200) NOT NULL default ""',
			'alter table query_history modify column `date_of_query` timestamp NOT NULL default CURRENT_TIMESTAMP',
				/* -------- */
			'alter table query_history modify column `subcorpus` varchar(200) NOT NULL default ""',
			'update query_history set subcorpus    = "" where subcorpus    = "no_subcorpus"',
			'update query_history set restrictions = "" where restrictions = "no_restriction"',
			
			'alter table saved_queries modify column `subcorpus` varchar(200) NOT NULL default ""',
			'update saved_queries set subcorpus    = "" where subcorpus    = "no_subcorpus"',
			'update saved_queries set restrictions = "" where restrictions = "no_restriction"',
			
			'alter table saved_dbs modify column `subcorpus` varchar(200) NOT NULL default ""',
			'update saved_dbs set subcorpus    = "" where subcorpus    = "no_subcorpus"',
			'update saved_dbs set restrictions = "" where restrictions = "no_restriction"',
			
			'alter table saved_freqtables modify column `subcorpus` varchar(200) NOT NULL default ""',
			'update saved_freqtables set subcorpus    = "" where subcorpus    = "no_subcorpus"',
			'update saved_freqtables set restrictions = "" where restrictions = "no_restriction"',
			'update saved_freqtables set restrictions = "" where restrictions = "no_restriction"',
				/*--------- */
	);
	foreach ($sql as $q)
		do_sql_query($q);

	/* 
	 * switching the subcorpus fields of the above tables to contain an integer ID representation rather than a name is more... complex. 
	 * (Why the change? because storing just the "name" creates an ambiguity: two subcorproa for different users/corpora might have the same "name".)
	 */
	
	/* saved_freqtables */
	$target_result = do_sql_query ('select freqtable_name, corpus, user, subcorpus from saved_freqtables');
	while ($o = mysqli_fetch_object($target_result))
	{
		if (!empty($o->subcorpus))
		{
			$seek_result = do_sql_query("select id from saved_subcorpora where corpus='{$o->corpus}' and user='{$o->user}' and name='{$o->subcorpus}'");
			/* the below should NEVER happen here because FTs are deleted when the SC is. Anwyay tho.... */
			if (0 == mysqli_num_rows($seek_result))
				$id = '-1'; /* because it's a signed integer field: so this is a pointer-to-nothing (fine for a deleted subcorpus). */ 
			else
				list($id) = mysqli_fetch_row($seek_result);
			do_sql_query("update saved_freqtables set subcorpus = '$id' where freqtable_name = '{$o->freqtable_name}'");
		}
	}
	
	/* saved_dbs */
	$target_result = do_sql_query ('select dbname, corpus, user, subcorpus from saved_dbs');
	while ($o = mysqli_fetch_object($target_result))
	{
		if (!empty($o->subcorpus))
		{
			$seek_result = do_sql_query("select id from saved_subcorpora where corpus='{$o->corpus}' and user='{$o->user}' and name='{$o->subcorpus}'");
			/* the below should NEVER happen here because DBs are deleted when the SC is. Anwyay tho.... */
			if (0 == mysqli_num_rows($seek_result))
				$id = '-1';
			else
				list($id) = mysqli_fetch_row($seek_result);
			do_sql_query("update saved_dbs set subcorpus = '$id' where dbname = '{$o->dbname}'");
		}
	}
	
	/* saved_queries */
	$target_result = do_sql_query ('select query_name, corpus, user, subcorpus from saved_queries');
	while ($o = mysqli_fetch_object($target_result))
	{
		if (!empty($o->subcorpus))
		{
			$seek_result = do_sql_query("select id from saved_subcorpora where corpus='{$o->corpus}' and user='{$o->user}' and name='{$o->subcorpus}'");
			/* the below should NEVER happen here because cached Qs are deleted when the SC is. Anwyay tho.... */
			if (0 == mysqli_num_rows($seek_result))
				$id = '-1'; 
			else
				list($id) = mysqli_fetch_row($seek_result);
			do_sql_query("update saved_queries set subcorpus = '$id' where query_name = '{$o->query_name}'");
		}
	}

	/* query history */
	$target_result = do_sql_query ('select instance_name, corpus, user, subcorpus from query_history');
	while ($o = mysqli_fetch_object($target_result))
	{
		if (!empty($o->subcorpus))
		{
			$seek_result = do_sql_query("select id from saved_subcorpora where corpus='{$o->corpus}' and user='{$o->user}' and name='{$o->subcorpus}'");
			/* the below is a step DESIGNED for this table really.........  */
			if (0 == mysqli_num_rows($seek_result))
				$id = '-1'; 
			else
				list($id) = mysqli_fetch_row($seek_result);
 			do_sql_query("update query_history set subcorpus = '$id' where instance_name = '{$o->instance_name}'");
		}
	}
	

	$sql = array(
			'alter table corpus_info modify column `primary_classification_field` varchar(64) default NULL',
			'alter table corpus_info add column `alt_context_word_att` varchar(20) default "" after `max_extended_context`',
	);
	foreach ($sql as $q)
		do_sql_query($q);
	
	upgrade_db_version_note('3.2.6');
}

/* 3.2.4->3.2.5 */
function upgrade_3_2_4()
{
	$sql = array(
		'alter table saved_queries drop column date_of_saving',
		'update saved_queries set simple_query = "" where simple_query IS NULL',
		'update saved_queries set cqp_query    = "" where cqp_query    IS NULL',
		'update saved_queries set postprocess  = "" where postprocess  IS NULL',
		'update saved_queries set hits_left    = "" where hits_left    IS NULL',
		'update saved_queries set save_name    = "" where save_name    IS NULL',
		'update saved_dbs     set postprocess  = "" where postprocess  IS NULL',
	);
	foreach ($sql as $q)
		do_sql_query($q);

	do_sql_query("update system_info set value = '3.2.5' where setting_name = 'db_version'");
}

/* 3.2.3->3.2.4 */
function upgrade_3_2_3()
{
	$sql = array(
		'alter table user_info add column `css_monochrome` tinyint(1) NOT NULL default 0 after use_tooltips',
		'drop table if exists `user_cookie_tokens`',
		'create table IF NOT EXISTS `user_cookie_tokens` (
				`token` bigint UNSIGNED NOT NULL default 0,
				`user_id` int NOT NULL,
				`creation`  int UNSIGNED NOT NULL default 0,
				`expiry`  int UNSIGNED NOT NULL default 0,
				key(`token`, `user_id`)
			) CHARSET utf8 COLLATE utf8_bin'
	);
	foreach ($sql as $q)
		do_sql_query($q);
	
	/* switch any existing verify-keys to new format. */
	$result = do_sql_query("select id, verify_key from user_info where verify_key is not null");
	while ($o = mysqli_fetch_object($result))
	{
		$hash = md5($o->verify_key);
		do_sql_query("update user_info set verify_key = '$hash' where id = {$o->id}");
	}
	
	do_sql_query("update system_info set value = '3.2.4' where setting_name = 'db_version'");
}

/* 3.2.1->3.2.2 */
function upgrade_3_2_1()
{
	$sql = array( 
		"create table IF NOT EXISTS `metadata_template_info` (
			`id` int unsigned NOT NULL AUTO_INCREMENT,
			`description` varchar(255) default NULL,
			`primary_classification` varchar(64) default NULL,
			PRIMARY KEY (`id`)
		) CHARSET utf8 COLLATE utf8_bin",

		"create table IF NOT EXISTS `metadata_template_content` (
			`template_id` int unsigned NOT NULL,
			`order_in_template` smallint unsigned,
			`handle` varchar(64) NOT NULL,
			`description` varchar(255) default NULL,
			`datatype`  tinyint(2) NOT NULL default " . METADATA_TYPE_FREETEXT . "
		) CHARSET utf8 COLLATE utf8_bin",
		
		"update system_info set value = '3.2.2' where setting_name = 'db_version'"
	);
	foreach ($sql as $q)
		do_sql_query($q);	
}

/* 3.1.16->3.2.0 */
function upgrade_3_1_16()
{
	$sql = array(
		'alter table corpus_info add column `cqp_name` varchar(255) NOT NULL default \'\' after `corpus`',
		'alter table corpus_info add column `access_statement` TEXT default NULL',
		'alter table corpus_info add column `uses_case_sensitivity` tinyint(1) NOT NULL default 0 after `primary_classification_field`',
		'alter table corpus_info add column `title` varchar(255) default \'\' after `visible`',
		'alter table corpus_info add column `css_path` varchar(255) default \'../css/CQPweb.css\' after `public_freqlist_desc`',
		'alter table corpus_info add column `main_script_is_r2l` tinyint(1) NOT NULL default 0 after `combo_annotation`',
		'alter table corpus_info add column `conc_s_attribute` varchar(64) NOT NULL default \'\' after `main_script_is_r2l`',
		'alter table corpus_info add column `conc_scope` smallint NOT NULL default 12 after `conc_s_attribute`',
		'alter table corpus_info add column `initial_extended_context` smallint NOT NULL default 100 after `conc_scope`',
		'alter table corpus_info add column `max_extended_context` smallint NOT NULL default 1100 after `initial_extended_context`',
		'alter table corpus_info add column `visualise_gloss_in_concordance` tinyint(1) NOT NULL default 0 after `max_extended_context`',
		'alter table corpus_info add column `visualise_gloss_in_context` tinyint(1) NOT NULL default 0 after `visualise_gloss_in_concordance`',
		'alter table corpus_info add column `visualise_gloss_annotation` varchar(20) default NULL after `visualise_gloss_in_context`',
		'alter table corpus_info add column `visualise_translate_in_concordance` tinyint(1) NOT NULL default 0 after `visualise_gloss_annotation`',
		'alter table corpus_info add column `visualise_translate_in_context` tinyint(1) NOT NULL default 0 after `visualise_translate_in_concordance`',
		'alter table corpus_info add column `visualise_translate_s_att` varchar(64) default NULL after `visualise_translate_in_context`',
		'alter table corpus_info add column `visualise_position_labels` tinyint(1) NOT NULL default 0 after `visualise_translate_s_att`',
		'alter table corpus_info add column `visualise_position_label_attribute` varchar(64) default NULL after `visualise_position_labels`',
		'alter table corpus_info add column `indexing_notes` TEXT default NULL', # NB column is added "LAST".

		'alter table text_metadata_fields modify column `handle` varchar(64) NOT NULL',
		'alter table text_metadata_values modify column `handle` varchar(200) NOT NULL',
		'alter table text_metadata_values modify column `field_handle` varchar(64) NOT NULL',
		'alter table text_metadata_fields add column `datatype` tinyint(2) NOT NULL default 0 after `description`',
		'update text_metadata_fields set datatype = 2',
		'update text_metadata_fields set datatype = 1 where is_classification = 1',
		/* NB this obsoletes the "is_classification" column, but we leave it for safety. */

		/* now, some general cleanup : tables whose collate should have been utf_bin all along, but for whatever reason, wasn't */
		'alter table `annotation_metadata` collate utf8_bin',
		'alter table `annotation_template_info` collate utf8_bin',
		'alter table `annotation_template_content` collate utf8_bin',
		'alter table `corpus_metadata_variable` collate utf8_bin',
		'alter table `saved_dbs` collate utf8_bin',
		'alter table `saved_freqtables` collate utf8_bin',
		'alter table `saved_subcorpora` collate utf8_bin',
		'alter table `user_memberships` collate utf8_bin',
		'alter table `user_privilege_info` collate utf8_bin',
		'alter table `query_history` collate utf8_bin',
		'alter table `system_processes` collate utf8_bin',
		'alter table `text_metadata_fields` collate utf8_bin',
		'alter table `text_metadata_values` collate utf8_bin',
		'alter table `user_info` collate utf8_bin',
		/* using utf8_bin for user_info implies the following for specific columnss: */
		'alter table `user_info` modify column `affiliation` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default NULL',
		'alter table `user_info` modify column `email` varchar(255) CHARSET utf8 COLLATE utf8_general_ci  default NULL',
		'alter table `user_info` modify column `realname` varchar(255) CHARSET utf8 COLLATE utf8_general_ci default NULL',
		
		/* more misc cleanup : new length for username */
		'alter table `query_history` modify column `user` varchar(64) default NULL',
		'alter table `saved_catqueries` modify column `user` varchar(64) default NULL',
		'alter table `saved_dbs` modify column `user` varchar(64) default NULL',
		'alter table `saved_matrix_info` modify column `user` varchar(64) default NULL',
		'alter table `saved_matrix_info` modify column `corpus` varchar(20) NOT NULL default \'\'',
		'alter table `saved_freqtables` modify column `user` varchar(64) default NULL',
		'alter table `saved_queries` modify column `user` varchar(64) default NULL',
		'alter table `saved_subcorpora` modify column `user` varchar(64) default NULL',
		'alter table `user_macros` modify column `user` varchar(64) default NULL',
		'alter table `user_info` modify column `username` varchar(64) NOT NULL',

		/* now, the 4 new database tables for XML management */
		"create table IF NOT EXISTS `xml_metadata` (
			`id` int NOT NULL AUTO_INCREMENT,
			`corpus` varchar(20) NOT NULL,
			`handle` varchar(64) NOT NULL,
			`att_family` varchar(64) NOT NULL default '',
			`description` varchar(255) default NULL,
			`datatype`  tinyint(2) NOT NULL default " . METADATA_TYPE_NONE . ",
			primary key(`id`),
			unique key (`corpus`, `handle`)
		) CHARSET utf8 COLLATE utf8_bin",
		"create table IF NOT EXISTS `xml_metadata_values` (
			`corpus` varchar(20) NOT NULL,
			`att_handle` varchar(64) NOT NULL,
			`handle` varchar(200) NOT NULL,
			`description` varchar(255) default NULL, 
			`category_num_words` int unsigned default NULL,
			`category_num_segments` int unsigned default NULL,
			primary key(`corpus`, `att_handle`, `handle`)
		) CHARSET utf8 COLLATE utf8_bin",
		"create table IF NOT EXISTS `xml_template_info` (
			`id` int unsigned NOT NULL AUTO_INCREMENT,
			`description` varchar(255) default NULL,
			PRIMARY KEY (`id`)
		) CHARSET utf8 COLLATE utf8_bin",
		"create table IF NOT EXISTS `xml_template_content` (
			`template_id` int unsigned NOT NULL,
			`order_in_template` smallint unsigned,
			`handle` varchar(64) NOT NULL,
			`att_family` varchar(64) NOT NULL default '',
			`description` varchar(255) default NULL,
			`datatype`  tinyint(2) NOT NULL default " . METADATA_TYPE_NONE . "
		) CHARSET utf8 COLLATE utf8_bin",
	);
	foreach ($sql as $q)
		do_sql_query($q);

	/* do the very last DB change! */
	do_sql_query("update system_info set value = '3.2.0' where setting_name = 'db_version'");
	
	/* because there is an extra step here, this merits breaking out of the loop and hard-exiting, naturellement */
	
	echo <<<ENDOFNOTE
	
	IMPORTANT MESSAGE
	=================
	
	The database has now upgraded as far v3.2.0; this involves a change to how corpora are stored on the system.
	Before you upgrade the database any further, you need to run the "load-pre-3.2-corpsettings.php" script to 
	make sure your corpus settings transition to the new format.
	
	This script now exits. Please run that other script, then (if you are on a later version than 3.2.0)
	run "upgrade-database.php" again.


ENDOFNOTE;

	global $Config;
	mysqli_close($Config->sql_link);
	exit;
}

/* 3.1.9->3.1.10 */
function upgrade_3_1_9()
{
	$sql = array(
		'alter table corpus_info add column `size_tokens` int NOT NULL DEFAULT 0 after `public_freqlist_desc`',
		'alter table corpus_info add column `size_texts`  int NOT NULL DEFAULT 0 after `size_tokens`',
		'alter table corpus_info add column `size_types`  int NOT NULL DEFAULT 0 after `size_tokens`'
	);
	foreach ($sql as $q)
		do_sql_query($q);
	
	/* now, install token / text counts for each corpus on the system */
	echo "Corpus metadata format has been changed: existing corpus info will now be updated. Please wait.\n";
	$result = do_sql_query('select corpus from corpus_info');
	while ($r = mysqli_fetch_row($result))
	{
		// tokens (and texts)
		if (0 < mysqli_num_rows(do_sql_query("show tables like 'text_metadata_for_{$r[0]}'")))
		{
			$inner = do_sql_query("select sum(words), count(*) from text_metadata_for_{$r[0]}");
			list($ntok, $ntext) = mysqli_fetch_row($inner);
			do_sql_query("update corpus_info set size_tokens = $ntok, size_texts = $ntext where corpus = '{$r[0]}'");
		}
		
		// types
		if (0 < mysqli_num_rows(do_sql_query("show tables like 'freq_corpus_{$r[0]}_word'")))
		{
			list($types) = mysqli_fetch_row(do_sql_query("select count(distinct(item)) from freq_corpus_{$r[0]}_word"));
			do_sql_query("update corpus_info set size_types = $types where corpus = '$r[0]'");
		}
		
		echo "Corpus info has been updated for ", $r[0], "!\n"; 
	}
	echo "Done updating existing corpus info.\n";
	
	/* do the very last DB change! */
	do_sql_query("update system_info set value = '3.1.10' where setting_name = 'db_version'");
}

/* 3.1.8->3.1.9 */
function upgrade_3_1_8()
{
	$sql = array(
		"create table IF NOT EXISTS `saved_matrix_info` (
           `id` int NOT NULL AUTO_INCREMENT,
           `savename` varchar(255),
           `user` varchar(255) default NULL,
           `corpus` varchar(255) NOT NULL default '',
           `subcorpus` varchar(255) default NULL,
           `unit` varchar(255) default NULL,
           `create_time` int(11) default NULL,
           primary key(`id`)
         ) CHARSET utf8 COLLATE utf8_bin",
		"create table IF NOT EXISTS `saved_matrix_features` (
            `id` int NOT NULL AUTO_INCREMENT,
            `matrix_id` int NOT NULL,
            `label` varchar(255) NOT NULL,
            `source_info` varchar(255) default NULL,
            primary key(`id`)
          ) CHARSET utf8 COLLATE utf8_bin"
	);
	foreach ($sql as $q)
		do_sql_query($q);

	
	/* do the very last DB change! */
	do_sql_query("update system_info set value = '3.1.9' where setting_name = 'db_version'");
}

/* 3.1.7->3.1.8 */
function upgrade_3_1_7()
{
	/* database format has not changed, but format of the postprocess string HAS. 
	 * So perform surgery on the saved-queries table to update it.
	 * 
	 * WARNING: if any new-format queries (using the new "item" postprocess)
	 * have been carried out between the code being updated and this script being run, 
	 * they will be corrupted by the oepration of this script.
	 */
	$count = 0;
	$result = do_sql_query("select query_name, postprocess from saved_queries where postprocess like 'item[%' or postprocess like '%~~item[%'");
	while ($o = mysqli_fetch_object($result))
	{
		$new_pp = preg_replace('/^item\[/', 'item[0~', $o->postprocess);
		$new_pp = preg_replace('/~~item\[/', '~~item[0~', $o->postprocess);
		$new_pp = mysqli_real_escape_string($new_pp);
		do_sql_query("UPDATE saved_queries set postprocess = '$new_pp' where query_name = '{$o->query_name}'");
		$count++;
	}
	echo "The format of $count cached queries has been updated to reflect changes in Frequency Breakdown in v3.1.8.\n\n";
	 
	/* delete databases associated with "item" postprocesses. */
	$result = do_sql_query("select dbname from saved_dbs where postprocess like 'item[%' or postprocess like '%~~item[%'");
	while ($o = mysqli_fetch_object($result))
	{
		do_sql_query("DROP TABLE IF EXISTS {$o->dbname}");
		do_sql_query("DELETE FROM saved_dbs where dbname = '{$o->dbname}'");
	}
	
	/* do the very last DB change! */
	do_sql_query("update system_info set value = '3.1.8' where setting_name = 'db_version'");
}

/* 3.1.4->3.1.5 */
function upgrade_3_1_4()
{
	$sql = array(
		'alter table annotation_template_content add column `order_in_template` smallint unsigned after `template_id`',
		'alter table annotation_template_info add column `primary_annotation` varchar(20) default NULL after `description`',
	);
	foreach ($sql as $q)
		do_sql_query($q);
	
	/* do the very last DB change! */
	do_sql_query("update system_info set value = '3.1.5' where setting_name = 'db_version'");
}

/* 3.1.3->3.1.4 */
function upgrade_3_1_3()
{
	$sql = array(
		'alter table user_info modify column `username` varchar(30) charset utf8 collate utf8_bin NOT NULL',
		'create table IF NOT EXISTS `user_captchas` (
		   `id` bigint unsigned NOT NULL AUTO_INCREMENT,
		   `captcha` char(6),
		   `expiry_time` int unsigned,
		   primary key (`id`)
		 ) CHARSET utf8 COLLATE utf8_bin',
		'alter table `annotation_metadata` add column `is_feature_set` tinyint(1) NOT NULL default 0 AFTER `description`',
		'create table IF NOT EXISTS `annotation_template_content` (
			`template_id` int unsigned NOT NULL,
			`handle` varchar(20) NOT NULL,
			`description` varchar(255) default NULL,
			`is_feature_set` tinyint(1) NOT NULL default 0,
			`tagset` varchar(255) default NULL,
			`external_url` varchar(255) default NULL
		) CHARSET utf8 COLLATE utf8_general_ci',
		'create table IF NOT EXISTS `annotation_template_info` (
			`id` int unsigned NOT NULL AUTO_INCREMENT,
			`description` varchar(255) default NULL,
			PRIMARY KEY (`id`)
		) CHARSET utf8 COLLATE utf8_general_ci'
	);
	foreach ($sql as $q)
		do_sql_query($q);
	
	/* do the very last DB change! */
	do_sql_query("update system_info set value = '3.1.4' where setting_name = 'db_version'");
}


/* this one is the huge one ....... 3.0.16->3.1.0 */
function upgrade_3_0_16()
{
	/* first, the pre-amendments from v 3.0.15 */
	if (1 > mysqli_num_rows(do_sql_query("show indexes from saved_dbs where Key_name = 'PRIMARY'")))
	{
		if (1 > mysqli_num_rows(do_sql_query("show indexes from saved_dbs where Key_name = 'dbname'")))
			do_sql_query('alter table saved_dbs drop key dbname');
		do_sql_query('alter table saved_dbs add primary key `dbname` (`dbname`)');
	}
	if (1 > mysqli_num_rows(do_sql_query("show indexes from mysql_processes where Key_name = 'PRIMARY'")))
		do_sql_query('alter table mysql_processes add primary key (`dbname`)');
	if (1 > mysqli_num_rows(do_sql_query("show indexes from saved_freqtables where Key_name = 'PRIMARY'")))
		do_sql_query('alter table saved_freqtables add primary key (`freqtable_name`)');
	if (1 > mysqli_num_rows(do_sql_query("show indexes from system_messages where Key_name = 'PRIMARY'")))
	{
		if (1 > mysqli_num_rows(do_sql_query("show indexes from system_messages where Key_name = 'message_id'")))
			do_sql_query('alter table system_messages drop key `message_id`');
		do_sql_query('alter table system_messages add primary key (`message_id`)');
	}
	
	/* now, the main course: 3.0.16 */
	
	$sql = array(
		'alter table user_settings    alter column username set default ""',
		'alter table saved_catqueries alter column corpus set default ""',
		'alter table saved_catqueries alter column dbname set default ""',
		'alter table saved_dbs alter column corpus set default ""',
		'alter table saved_subcorpora alter column subcorpus_name set default ""',
		'alter table saved_subcorpora alter column corpus set default ""',
		'alter table saved_freqtables alter column subcorpus set default ""',
		'alter table saved_freqtables alter column corpus set default ""',
		'alter table system_messages modify header varchar(150) default ""',
		'alter table system_messages modify fromto varchar(150) default NULL',
		'alter table user_macros alter column username set default ""',
		'alter table user_macros alter column macro_name set default ""',
		'alter table user_macros add column `id` int NOT NULL AUTO_INCREMENT FIRST, add primary key (`id`)',
		'alter table xml_visualisations alter column corpus set default ""',
		'alter table xml_visualisations alter column element set default ""',
		'alter table xml_visualisations drop primary key',
		'alter table xml_visualisations add column `id` int NOT NULL AUTO_INCREMENT FIRST, add primary key (`id`)',
		'alter table xml_visualisations add unique key(`corpus`, `element`, `cond_attribute`, `cond_regex`)',
		/* The GREAT RENAMING  and rearrangement of main corpus/user tables */
		'rename table mysql_processes to system_processes',
		'rename table user_settings to user_info',
		'rename table corpus_metadata_fixed to corpus_info',
		'alter table user_info drop primary key',
		'alter table user_info add column `id` int NOT NULL AUTO_INCREMENT FIRST, add primary key (`id`)',
		'alter table user_info add unique key (`username`)',		
		'alter table corpus_info drop primary key',
		'alter table corpus_info add column `id` int NOT NULL AUTO_INCREMENT FIRST, add primary key (`id`)',
		'alter table corpus_info add unique key (`corpus`)',
		'alter table corpus_categories drop column idno',
		'alter table corpus_categories add column `id` int NOT NULL AUTO_INCREMENT FIRST, add primary key (`id`)',
		'alter table annotation_mapping_tables drop key `id`',
		'update annotation_mapping_tables set id="oxford_simple_tags" where id="oxford_simplified_tags"',
		'update annotation_mapping_tables set id="rus_mystem_classes" where id="russian_mystem_wordclasses"',
		'update annotation_mapping_tables set id="nepali_simple_tags" where id="simplified_nepali_tags"',
		'update corpus_info set tertiary_annotation_tablehandle="oxford_simple_tags" where tertiary_annotation_tablehandle="oxford_simplified_tags"',
		'update corpus_info set tertiary_annotation_tablehandle="rus_mystem_classes" where tertiary_annotation_tablehandle="russian_mystem_wordclasses"',
		'update corpus_info set tertiary_annotation_tablehandle="nepali_simple_tags" where tertiary_annotation_tablehandle="simplified_nepali_tags"'
	);
	foreach ($sql as $q)
		do_sql_query($q);
	
	$result = do_sql_query("select id from annotation_mapping_tables where char_length(id) > 20");
	while ($r = mysqli_fetch_row($result))
	{
		list($oldhandle) = $r;
		echo "WARNING. Annotation mapping table handle '$oldhandle' is too long for the new DB version. Please enter one of 20 characters or less.\n";
		for($continue = true; $continue; )
		{
			$newhandle = get_variable_word('a new handle for this table');
			$continue = false;
			
			if (strlen($newhandle) > 20)
			{
				echo "Sorry, that name is too long. 20 characters or less please!\n";
				$continue = true;
			}
			$result = do_sql_query("select id from annotation_mapping_tables where id = $newhandle");
			if (0 < mysqli_num_rows($result))
			{
				echo "Sorry, that handle already exists. Suggest another please!\n";
				$continue = true;
			}
		}
		echo "thank you, replacing the handle now.........\n";
		
		do_sql_query("update annotation_mapping_tables set id='$newhandle' where id='$oldhandle'");
		do_sql_query("update corpus_info set tertiary_annotation_tablehandle='$newhandle' where tertiary_annotation_tablehandle='$oldhandle'");
	}

	/* ok, with that fixed, back to just running lists of commands.... */
	
	$sql = array(
		'alter table annotation_mapping_tables CHANGE `id` `handle` varchar(20) NOT NULL, add primary key (`handle`)',
		/* some new info fields for the corpus table... for use later. */
		'alter table corpus_info add column `is_user_corpus` tinyint(1) NOT NULL default 0',
		'alter table corpus_info add column `date_of_indexing` timestamp NOT NULL default CURRENT_TIMESTAMP',
		/* let's get the system_info table */
		'create table IF NOT EXISTS `system_info` (
		   setting_name varchar(20) NOT NULL collate utf8_bin,
		   value varchar(255),
		   primary key(`setting_name`)
		 ) CHARSET utf8 COLLATE utf8_general_ci',
		"insert into system_info (setting_name, value) VALUES ('db_version',  '3.0.16')",	# bit pointless, but establishes the last-SQL template
		/* now standardise length of usernames across all tables to THIRTY. */
		'alter table user_macros drop key username, CHANGE `username`  `user` varchar(30) NOT NULL, add unique key (`user`, `macro_name`)',
		'alter table user_macros CHANGE macro_name `macro_name` varchar(20) NOT NULL default ""',
		'alter table saved_queries modify `user` varchar(30) default NULL',
		'alter table saved_catqueries modify `user` varchar(30) default NULL',
		'alter table query_history modify `user` varchar(30) default NULL',
		'alter table user_info modify `username` varchar(30) NOT NULL',
		/* new tables for the new username system */
		'create table IF NOT EXISTS `user_groups` (
		   `id` int NOT NULL AUTO_INCREMENT,
		   `group_name` varchar(20) NOT NULL UNIQUE COLLATE utf8_bin,
		   `description` varchar(255) NOT NULL default "",
		   `autojoin_regex` text,
		   primary key (`id`)
		 ) CHARSET utf8 COLLATE utf8_general_ci',
		 'create table IF NOT EXISTS `user_memberships` 
			(`user_id` int NOT NULL,`group_id` int NOT NULL,`expiry_time` int UNSIGNED NOT NULL default 0)
			CHARSET utf8 COLLATE utf8_general_ci',
		'insert into user_groups (group_name,description)values("superusers","Users with admin power")',
		'insert into user_groups (group_name,description)values("everybody","Group to which all users automatically belong")'
	);
	foreach ($sql as $q)
		do_sql_query($q);
	
	echo "User groups are managed in the database now, not in the Apache htgroup file.\n";
	echo "If you want to re-enable your old groups, please use load-pre-3.1-groups.php.\n";
	echo "(Please acknowledge.)\n";
	get_enter_to_continue();
	
	/* back to DB changes again */
	
	$sql = array(
		'alter table user_info add column `passhash` char(61) AFTER email',
		'alter table user_info add column `acct_status` tinyint(1) NOT NULL default 0 AFTER passhash',
		/* all existing users count as validated. */
		'update user_info set acct_status = ' . USER_STATUS_ACTIVE,
		'alter table user_info add column `expiry_time` int UNSIGNED NOT NULL default 0 AFTER acct_status',
		'alter table user_info add column `last_seen_time` timestamp NOT NULL default CURRENT_TIMESTAMP AFTER expiry_time',
		'alter table user_info add column `password_expiry_time` int UNSIGNED NOT NULL default 0 AFTER expiry_time',
	);
	foreach ($sql as $q)
		do_sql_query($q);
	
	/* CONVERT EXISTING PASSWORDS INTO PASSHASHES */
	echo "about to shift password system over to hashed-values in the database....\n";
	echo "all users whose accounts go back to the era before CQPweb kept passwords in the database will\n";
	echo "have their password changed to the string ``change_me'' (no quotes) and a near-future expiry date set on that password;\n";
	echo "depending on your code version, password expiry may or may not be implemented. (Please acknowledge).\n";
	get_enter_to_continue();
	
	$result = do_sql_query("select username, password from user_info");
	$t = time() + (7 * 24 * 60 * 60);
	while ($o = mysqli_fetch_object($result))
	{
		if (empty($o->password))
		{
			$extra =  ", password_expiry_time = $t";
			$o->password='change_me';
		}
		else
			$extra = '';
		
		$passhash = generate_new_hash_from_password($o->password);
		do_sql_query("update user_info set passhash = '$passhash'$extra where username = '{$o->username}'");
	}
	echo "done transferring passwords to secure encrypted form. Old passwords will NOT be deleted.\n";
	echo "Once you are satisfied the database transfer has worked correctly, you should MANUALLY run\n";
	echo "the following MySQL statement: \n";
	echo "    alter table `user_info` drop column `password`\n";
	echo "Please acknowledge.\n";
	get_enter_to_continue();
	
	/* back to DB changes again */
	
	$sql = array(
		"alter table user_info add column `verify_key` varchar(32) default NULL AFTER acct_status",
		"create table IF NOT EXISTS `user_cookie_tokens` (
			`token` char(33) NOT NULL default '__token' UNIQUE,
			`user_id` int NOT NULL,
			`expiry`  int UNSIGNED NOT NULL default 0
			) CHARSET utf8 COLLATE utf8_bin",
		"alter table user_info modify column `email` varchar(255) default NULL",
		"alter table user_info modify column `realname` varchar(255) default NULL",
		"alter table user_info add column `affiliation` varchar(255) default NULL after `email`",
		"alter table user_info add column `country` char(2) default '00' after `affiliation`",
		"create table IF NOT EXISTS `user_privilege_info` (
			`id` int NOT NULL AUTO_INCREMENT,
			`description` varchar(255) default '',
			`type` tinyint(1) unsigned default NULL,
			`scope` text,
			primary key(`id`)
			) CHARSET utf8 COLLATE utf8_general_ci",
		"create table IF NOT EXISTS `user_grants_to_groups` 
			(`group_id` int NOT NULL,`privilege_id` int NOT NULL,`expiry_time` int UNSIGNED NOT NULL default 0) 
			CHARSET utf8 COLLATE utf8_general_ci",
		"create table IF NOT EXISTS `user_grants_to_users` 
			(`user_id` int NOT NULL,`privilege_id` int NOT NULL,`expiry_time` int UNSIGNED NOT NULL default 0) 
			CHARSET utf8 COLLATE utf8_general_ci",
		"alter table user_info add column `acct_create_time` timestamp NOT NULL default 0 after `last_seen_time`"
	);
	foreach ($sql as $q)
		do_sql_query($q);
	
	echo "User privileges are managed in the database now, not in Apache htaccess files.\n";
	echo "If you want to re-import your old group access privileges, please use load-pre-3.1-privileges.php.\n";
	echo "(Please acknowledge.)\n";
	get_enter_to_continue();
	
	/* do the very last DB change! */
	do_sql_query("update system_info set value = '3.1.0' where setting_name = 'db_version'");
}




