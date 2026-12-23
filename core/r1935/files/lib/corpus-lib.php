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
 * 
 * @file
 * 
 * Functions acting on corpora (system and user)
 * 
 * ===============================================================================
 * 
 * The object covered here is the CORPUS (and the related minor object of a CORPUS CATEGORY).
 * 
 * Note that all the corpus functions were written long, long ago, when CQPweb only ever
 * operated "inside" a particular corpus:  the admin interface, main entry screen, and user
 * account screen were not even twinkles in my eye. So, at the time, the corpus argument
 * was totally superfluous: the corpus name could always be globalled in. 
 * 
 * In retrospect, and with an extra 8 years or so of software dev experience,
 * the shortcomings of this design are pretty fucking obvious.
 * 
 * That led, circa 2015, to the abomination that is the function safe_specified_or_global_corpus()
 * which globals the corpus name in if its parameter is NULL, but otherwise accepts a string
 * parameter.
 * 
 * In 2019, this was scrubbed out of the code by making all calls specify a corpus.
 * 
 * And yes, I know I should have used integer IDs for database objects. 
 * I was in fact teaching myself both PHP and MySQL at the time. 
 * 
 */



/*
 * ==========================
 * CORPUS CATEGORY MANAGEMENT
 * ==========================
 */


/** 
 * Returns a list of currently-defined corpus categories, as an array (integer keys = id numbers).
 * 
 * This list is never empty (if the database table is empty, a default entry "uncategorised" is created
 * with id number 1 (since 1 is the default category that new corpora have first off....).
 * 
 * @return array
 */
function list_corpus_categories() : array
{
	$result = do_sql_query("select id, label from corpus_categories order by sort_n asc");
	if (1 > mysqli_num_rows($result))
	{
		do_sql_query("ALTER TABLE `corpus_categories` AUTO_INCREMENT=1");
		do_sql_query("insert into `corpus_categories` (`id`, `label`, `sort_n`) values (1, 'Uncategorised', 0)");
		return array(1=>'Uncategorised');
	}
	$list_of_cats = array();
	while ($r=mysqli_fetch_row($result))
		$list_of_cats[$r[0]] = $r[1];
	return $list_of_cats;
}


function update_corpus_category_sort(int $category_id, int $new_sort_n) : void
{
	do_sql_query("update `corpus_categories` set `sort_n` = $new_sort_n where `id` = $category_id");
}

function delete_corpus_category(int $category_id) : void
{
	do_sql_query("delete from `corpus_categories` where id = $category_id");
}

function add_corpus_category(string $label, int $initial_sort_n = 0) : void
{
	$label = escape_sql($label);
	if (!empty($label))
		do_sql_query("insert into `corpus_categories` (`label`, `sort_n`) values ('$label', $initial_sort_n)");
}




/*
 * =================================
 * DEALING WITH THE CORPUS AS ENTITY
 * =================================
 */


/**
 * Queries whether a given corpus handle exists on the system.
 * 
 * Works for user corpora as well as system corpora. 
 * 
 * @param  string $corpus        Handle of a corpus.
 * @return bool
 */
function corpus_exists_by_handle(string $corpus) : bool
{
	$corpus = escape_sql($corpus);
	return sql_has_results("select id from corpus_info where corpus = '$corpus'");
}


/**
 * Queries whether a given corpus handle exists on the system.
 * 
 * Works for user corpora as well as system corpora. 
 * 
 * @param  int  $corpus_id        ID of a corpus.
 * @return bool
 */
function corpus_exists_by_id(int $corpus_id) : bool
{
	return sql_has_results("select id from corpus_info where id = $corpus_id");
}


/**
 * Convert a corpus ID to handle string. Abort if no such corpus. 
 * @param  int    $id       Integer ID of corpus. 
 * @return string           Handle for corpus.
 */
function corpus_id_to_name(int $id) : string
{
	$h = get_sql_value("select corpus from corpus_info where id = $id");
	if (empty($h))
		exiterror("ERROR: Invalid corpus ID specified at database level.");
	return $h;
}

/**
 * Convert a corpus handle to an integer ID. Abort if no such corpus. 
 * @param  string $handle   Handle for corpus.
 * @return int              Integer ID of corpus. 
 */
function corpus_name_to_id(string $handle) : int
{
	static $cache = [];
	if (!isset($cache[$handle]))
	{
		$sql_handle = escape_sql($handle);
		$cache[$handle] = get_sql_value("select id from corpus_info where corpus = '$sql_handle'");
		if (false === $cache[$handle])
			exiterror("ERROR: Invalid corpus handle specified at database level.");
	}
	return $cache[$handle];
}


/**
 * Reads integer "cID" (or oldstyle "cId") parameter in GET and uses it to generate a corpus info object. 
 * Aborts the program if the corpus does not exist, or if neither parameter is present.
 * 
 * @return object   User object; program aborts if the user does not exist.
 */
function safe_corpus_info_from_get() : object
{
	/* key used to be cId, but now we want to change to cID (to match userID used elsewhere */
	if (isset($_GET['cId']))
		$id = (int)$_GET['cId'];
	else if (isset($_GET['cID']))
		$id = (int)$_GET['cID'];
	else
		exiterror("No corpus specified!");
	
	if (!($c_info = get_corpus_info_by_id($id)))
		exiterror("That corpus does not exist.");
	
	return $c_info;
}


/**
 * Returns a list of all the corpora (referred to by handles) currently in the system, as a flat array.
 * DOES NOT include users' own corpora unless false is passed as an argument.
 * 
 * @return array     Array of corpus handles, ordered alphabetically.
 */
function list_corpora(bool $system_only = true) : array
{
	$where = $system_only ? ' where `owner` IS NULL ' : '' ;
	return list_sql_values("select `corpus` from `corpus_info` $where order by `corpus` asc");
}


/** 
 * Returns a list of all the corpora currently in the system, as a hash (from ID to handle).
 * DOES NOT include users' own corpora unless false is passed as an argument.
 * 
 * @return array     Map of corpus IDs to handles, ordered numerically (by the IDs).
 */
function list_corpora_as_id_map(bool $system_only = true) : array
{
	$where = $system_only ? ' where `owner` IS NULL ' : '' ;
	return list_sql_values_as_map("select `id`, `corpus` from corpus_info $where order by `id` asc", "id", "corpus");
}


/** 
 * Returns a list of all the corpora (referred to by integer IDs) currently in the system, as a flat array.
 * DOES NOT include users' own corpora unless false is passed as an argument.
 * 
 * @return array     Array of corpus ID ints, ordered numerically.
 */
function list_corpora_by_id(bool $system_only = true) : array
{
	$where = $system_only ? ' where `owner` IS NULL ' : '' ;
	return list_sql_values("select `id` from `corpus_info` $where order by `id` asc");
}


/** 
 * Returns a list of all the corpora currently in the system, as a hash (from handle to descriptive title).
 * DOES NOT include users' own corpora unless false is passed as an argument.
 * 
 * @return array     Map of corpus handles to descriptions, ordered alphabetically (by description).
 */
function list_corpora_with_titles(bool $system_only = true) : array
{
	$where = $system_only ? ' where `owner` IS NULL ' : '' ;
	return list_sql_values_as_map("select `corpus`, `title` from `corpus_info` $where order by `title` asc", 'corpus', 'title');
}


/**
 * A quick way to get a list of the fields in the corpus_info table - which some of the functions
 * dealing with that table need.
 */
function list_corpus_info_sql_fields() : array
{
	static $cache = null;
	
	if (is_null($cache))
		$cache = array_keys(mysqli_fetch_assoc(do_sql_query("select * from `corpus_info` limit 1")));
	
	return $cache;
}


/** The corpus info functions cache DB reads in static local vars; this flushes the statics. */ 
function flush_corpus_info_caches() : void
{
	get_corpus_info('', false);
	get_corpus_info_by_id(0, false);
}


/**
 * Gets a database info object for the specified corpus.
 * Returns null if the string argument is not a handle for an existing corpus.
 */
function get_corpus_info(string $corpus, bool $use_cache = true) : ?object
{
	/* we cache results, because the same corpus info will often be queried many time per script;
	 * indeed, the majority of CQPweb runs use only one corpus!    */
	static $cache = array();
	if (!$use_cache)
		$cache = array();
	
	if (!handle_check($corpus, HANDLE_MAX_CORPUS))
		return null;
	
	if (!isset($cache[$corpus]))
	{
	
		$o = get_sql_object("select * from corpus_info where corpus = '$corpus'");
		if (null === $o)
			return null;
		else
		{
			$cache[$corpus] = $o;
		
			// bodge, to make sure we have both "corpus" and "handle".... for changeover purposes.
			if (isset($cache[$corpus]->corpus))
				$cache[$corpus]->handle = $cache[$corpus]->corpus;
			else if (isset($cache[$corpus]->handle))
				$cache[$corpus]->corpus = $cache[$corpus]->handle;
			// end bodge. See alos get_all_corpora info.
		}
	}
	
	return $cache[$corpus];
}


/**
 * Gets a database info object for the specified corpus.
 * Returns null if the integer argument is not an ID number for an existing corpus.
 */
function get_corpus_info_by_id(int $corpus_id, bool $use_cache = true) : ?object
{
	/* see note above re: cache */
	static $cache = array();
	if (!$use_cache)
		$cache = array();
	
	if (!isset($cache[$corpus_id]))
	{
// 		$result = do_sql_query("select * from `corpus_info` where `id` = $corpus_id");
		$o = get_sql_object("select * from `corpus_info` where `id` = $corpus_id");
		if (null === $o)
			return null;
		else
		{
			$cache[$corpus_id] = $o;
		
			// bodge, to make sure we have both "corpus" and "handle".... for changeover purposes.
			if (isset($cache[$corpus_id]->corpus))
				$cache[$corpus_id]->handle = $cache[$corpus_id]->corpus;
			else if (isset($cache[$corpus_id]->handle))
				$cache[$corpus_id]->corpus = $cache[$corpus_id]->handle;
			// end bodge. See alos get_all_corpora info. 
		}
	}
	
	return $cache[$corpus_id];
}


/**
 * Gets an array of corpus_info objects. The array keys are the corpus
 * handles (the corpus field in the database). The array is sorted by these keys.
 * 
 * User corpora are not included.
 * 
 * If a regex argument is supplied, then only corpora whose "name" 
 * (the SQL 'corpus' field) matches the regex will be included in the returned array.
 * Regex syntax is PCRE, not MySQL-REGEXP!
 */
function get_all_corpora_info(?string $regex = null) : array
{
	$list = array();
	$result = do_sql_query("select * from corpus_info where `owner` IS NULL order by corpus asc");
	while ($o = mysqli_fetch_object($result))
	{
		// bodge, to make sure we have both "corpus" and "handle".... for changeover purposes.
		if (isset($o->corpus))
			$o->handle = $o->corpus;
		else if (isset($o->handle))
			$o->corpus = $o->handle;
		// end bodge. See alos get_corpus_info. 
		
		if ($regex)
			if (!preg_match("|$regex|", $o->handle))
				continue;
		
		$list[$o->handle] = $o;	
	}
	return $list;
}


function get_all_corpora_info_by_id() : array
{
	$list = [];
	$result = do_sql_query("select * from corpus_info where `owner` IS NULL order by id asc");
	while ($o = mysqli_fetch_object($result))
	{
		// see note above
		if (isset($o->corpus))
			$o->handle = $o->corpus;
		else if (isset($o->handle))
			$o->corpus = $o->handle;
		$list[$o->id] = $o;
	}
	return $list;
}


/** returns a list of all the text IDs in the specified corpus, as a flat array */
function list_texts_in_corpus(int $corpus_id) : array
{
	$tm_table = compose_text_metadata_tablename_by_id($corpus_id);
	return list_sql_values("select `text_id` from `$tm_table`");
}




/**
 * Gets an item of corpus metadata, either from the corpus_info table, or the corpus_metadata_variable table.
 * 
 * Normally, it's better just to get a DB object with all items.
 * 
 * Returns a string; should be used with string-ish fields.
 */
function get_corpus_metadata(int $corpus_id, string $field) : string
{
	$field = escape_sql($field);

	/* we either interrogate corpus_info or corpus_metadata_variable */
	if (in_array($field, list_corpus_info_sql_fields()))
	{
		global $Corpus;
		/* if we are interrogating the global corpus, we do not need to re-query the database. */
		if ($Corpus->specified && $corpus_id == $Corpus->id)
			return (string)$Corpus->$field;
			/* the above typecast is in case of null or false.*/
		else
			$sql = "select `$field` from `corpus_info` where `id` = $corpus_id";
	}
	else
		$sql = "select `value` from `corpus_metadata_variable` where `corpus_id` = $corpus_id AND `attribute` = '$field'";

	$value = get_sql_value($sql);

	/* another check for null / false */
	if (empty($value))
		return '';
	return $value;
}




/**
 * Gets the string identifier of the collation to be used by dynamic databases
 * built for the compulsory WORD attribute of a particular corpus.
 * 
 * Argument is a corpus object (from the DB).
 * 
 * @param  object  $corpus_info   Info object for the corpus.
 * @return string
 */
function report_corpus_word_collate(object $corpus_info) : string 
{
	/* this encapsulates collation setup, so when we use more than just these 2,
	 * we can simply set matters up here, and everything else should cascade. */
//	return get_best_sql_collation($corpus_info->case_sensitive, $corpus_info->accent_sensitive);
	
	// TODO this function is ultimately unnecessary, we can get it in most places we neecd it 
	// from $Corpus->word_collate, or if for another corpus, direclty, from the argumetn object.
	return $corpus_info->word_collate;
}




/**
 * Returns an array of arrays; inner arrays are database objects with properties attribute/value.
 *  
 * @param  int   $corpus_id
 * @return array               Array (possibly empty) as described above.
 */
function get_all_variable_corpus_metadata(int $corpus_id) : array
{
	return get_all_sql_objects("select `attribute`, `value` from `corpus_metadata_variable` where `corpus_id` = $corpus_id");
}



/**
 * Adds an attribute-value pair to the variable-metadata table.
 * 
 * Note, there is no requirement for attribute names to be unique.
 */
function add_variable_corpus_metadata(int $corpus_id, string $attribute, string $value) : void
{
	global $User;
	
	if (!$User->is_admin_or_owner_by_id($corpus_id))
		exiterror("Your user account does not have permission to perform that operation.");
	
	$attribute = escape_sql($attribute);
	$value     = escape_sql($value);
	
	do_sql_query("insert into corpus_metadata_variable (corpus_id, attribute, value) values ($corpus_id, '$attribute', '$value')");
}


/**
 * Deletes an attribute-value pair from the variable-metadata table.
 * 
 * The pair to be deleted must both be specified, as well as the corpus,
 * because there is no requirement that attribute names be unique.
 */
function delete_variable_corpus_metadata(int $corpus_id, string $attribute, string $value) : void
{
	global $User;
	
	if (!$User->is_admin_or_owner_by_id($corpus_id))
		exiterror("Your user account does not have permission to perform that operation.");
	
	$attribute = escape_sql($attribute);
	$value     = escape_sql($value);
	
	do_sql_query("delete from `corpus_metadata_variable` 
					where `corpus_id` =  $corpus_id
					and   `attribute` = '$attribute'
					and   `value`     = '$value'");
}



/**
 * Update one or more of the corpus annotation fields (primary, 2ndary etc.) - pass in values to update as a
 * map [field=>value]. If a field is not in there, it is left unchanged; any empty value sets the DB field to NULL.
 */
function update_corpus_ceql_bindings(int $corpus_id, array $update_array) : void
{
	flush_corpus_info_caches();
	
	foreach (CEQL_AVAILABLE_BINDINGS as $field)
		if (array_key_exists($field, $update_array))
			do_sql_query("update `corpus_info` set `$field` = " 
				. (empty($update_array[$field]) ? 'NULL' : ("'". escape_sql($update_array[$field]) . "'") )
				. " where `id` = $corpus_id")
				;
}


/**
 * 
 * @param  int    $corpus_id  Corpus ID.
 * @param  string $which      One of the CEQL fields-to-bind-to (use a CEQL_BIND constant!)
 * @param  string $handle     Handle of the annotation or mapping table.
 * @return bool               True iff it worked.
 */
function set_corpus_ceql_binding(int $corpus_id, string $which, string $handle) : bool
{
	if (!in_array($which, CEQL_AVAILABLE_BINDINGS))
		return false;

	if (CEQL_BIND_TERTIARY_TABLE == $which)
	{
		if (!empty($handle))
			if (!get_tertiary_mapping_table($handle))
				return false;
	}
	else
	{
		if (!empty($handle))
			if (!check_is_real_corpus_annotation($corpus_id, $handle))
				return false;
	}

	flush_corpus_info_caches();

	do_sql_query("update `corpus_info` set `$which` = " . (empty($handle)?'NULL':"'$handle'") . " where `id` = $corpus_id");

	return 1 == get_sql_affected_rows();
}

function update_corpus_category(int $corpus_id, int $newcat) : void
{
	do_sql_query("update corpus_info set `corpus_cat` = $newcat where `id` = $corpus_id");
	flush_corpus_info_caches();
}

function update_corpus_title(int $corpus_id, string $newtitle) : void
{
	$newtitle = escape_sql($newtitle);
	do_sql_query("update corpus_info set `title` = '$newtitle' where `id` = $corpus_id");
	flush_corpus_info_caches();
}

function update_corpus_language(int $corpus_id, string $newlang) : void
{
	$newlang = escape_sql(substr($newlang, 0, 3)); /* valid ISO 639 codes are 3 chars long, ASCII. */
	do_sql_query("update corpus_info set `language` = '$newlang' where `id` = $corpus_id");
	flush_corpus_info_caches();
}

function update_corpus_colour_scheme(int $corpus_id, string $newcolscheme) : void
{
	$newcolscheme = escape_sql($newcolscheme);
	do_sql_query("update corpus_info set `colour_scheme` = '$newcolscheme' where `id` = $corpus_id");
	flush_corpus_info_caches();
}

function update_corpus_external_url(int $corpus_id, string $newurl) : void
{
	$newurl = escape_sql($newurl);
	do_sql_query("update corpus_info set `external_url` = '$newurl' where `id` = $corpus_id");
	flush_corpus_info_caches();
}

function update_corpus_primary_classification_field(int $corpus_id, string $newclassification) : void
{
	assert_good_handle($newclassification, HANDLE_MAX_FIELD);
	do_sql_query("update corpus_info set `primary_classification_field` = '$newclassification' where `id` = $corpus_id");
	flush_corpus_info_caches();
}

function update_corpus_main_script_is_r2l(int $corpus_id, bool $newval) : void
{
	$sqlbool = ($newval ? '1' : '0');
	do_sql_query("update corpus_info set `main_script_is_r2l` = $sqlbool where `id` = $corpus_id");
	flush_corpus_info_caches();
}

function update_corpus_case_sensitive(int $corpus_id, bool $newval) : void
{
	$sqlbool = ($newval ? '1' : '0');
	do_sql_query("update corpus_info set `case_sensitive` = $sqlbool where `id` = $corpus_id");
	flush_corpus_info_caches();
	update_corpus_word_collate($corpus_id);
}

function update_corpus_accent_sensitive(int $corpus_id, bool $newval) : void
{
	$sqlbool = ($newval ? '1' : '0');
	do_sql_query("update corpus_info set `accent_sensitive` = $sqlbool where `id` = $corpus_id");
	flush_corpus_info_caches();
	update_corpus_word_collate($corpus_id);
}

/** No "new value" needed, the collate is updated based on case_sensitive and accent_sensitive. */
function update_corpus_word_collate(int $corpus_id) : void
{
	/* cqpweb-add-on-suite fix: CQPweb looked the corpus up by name with its number, and updated every corpus (no where clause) */
	if (null === ($c_info = get_corpus_info_by_id($corpus_id)))
		return;
	$word_collate = get_best_sql_collation((bool)$c_info->case_sensitive, (bool)$c_info->accent_sensitive);
	do_sql_query("update corpus_info set word_collate = '$word_collate' where id = $corpus_id");
	flush_corpus_info_caches();
}

function update_corpus_conc_scope(int $corpus_id, int $newcount, string $newunit) : void
{
	$newunit = escape_sql($newunit);
	do_sql_query("update corpus_info set `conc_scope` = $newcount, `conc_s_attribute` = '$newunit' where `id` = $corpus_id");
	flush_corpus_info_caches();
}

function update_corpus_initial_extended_context(int $corpus_id, int $newval) : void
{
	do_sql_query("update corpus_info set initial_extended_context = $newval where `id` = $corpus_id");
	flush_corpus_info_caches();
}

function update_corpus_max_extended_context(int $corpus_id, int $newval) : void
{
	do_sql_query("update corpus_info set max_extended_context = $newval where `id` = $corpus_id");
	flush_corpus_info_caches();
}

/** If null or an empty string is passed as the "new value" parameter, this switches back to "do not make alt view available" */
function update_corpus_alt_context_word_att(int $corpus_id, ?string $newval) : void
{
	if (empty($newval))
		do_sql_query("update corpus_info set alt_context_word_att = DEFAULT where `id` = $corpus_id");
	else if (check_is_real_corpus_annotation($corpus_id, $newval))
		do_sql_query("update corpus_info set alt_context_word_att = '$newval' where `id` = $corpus_id");
}

function update_corpus_alt_context_hide_empty(int $corpus_id, bool $newval)
{
	$sqlbool = ($newval ? '1' : '0');
	do_sql_query("update corpus_info set `alt_context_hide_empty` = $sqlbool where `id` = $corpus_id");
	flush_corpus_info_caches();
}

function update_corpus_visible(int $corpus_id, bool $newval) : void
{
	$sqlbool = ($newval ? '1' : '0');
	do_sql_query("update corpus_info set visible = $sqlbool where `id` = $corpus_id");
	flush_corpus_info_caches();
}

/** if the attribute parameter is null or empty string, show will be taken as false. */
function update_corpus_visualisation_position_labels(int $corpus_id, bool $show, ?string $attribute) : void
{
	if (empty($attribute))
	{
		$attribute_sql = 'NULL';
		$show = '0';
	}
	else
	{
		$attribute_sql = '\'' . escape_sql($attribute) . '\'';
		$show = ($show ? '1' : '0');
	}
	do_sql_query("update corpus_info set
							visualise_position_labels = $show,
							visualise_position_label_attribute = $attribute_sql 
						where `id` = $corpus_id");
	flush_corpus_info_caches();
}

/** If null or an empty string is passed as the annot parameter, then that DB field is set to default (null) and both in_conc and in_context are treated as false  */
function update_corpus_visualisation_gloss(int $corpus_id, bool $in_concordance, bool $in_context, ?string $annot) : void
{
	if (empty($annot))
	{
		$annot_sql = 'DEFAULT';
		$in_concordance = $in_context = '0';
	}
	else
	{
		$annot_sql = '\'' . escape_sql($annot)  . '\'';
		$in_concordance = ($in_concordance ? '1' : '0');
		$in_context     = ($in_context     ? '1' : '0');
	}
	do_sql_query("update corpus_info set
							visualise_gloss_in_concordance = $in_concordance,
							visualise_gloss_in_context     = $in_context,
							visualise_gloss_annotation     = $annot_sql
						where `id` = $corpus_id");
	flush_corpus_info_caches();
}

/** If null or an empty string is passed as the s_att parameter, then that DB field is set to default (null) and both in_conc and in_context are treated as false  */
function update_corpus_visualisation_translate(int $corpus_id, bool $in_concordance, bool $in_context, ?string $s_att) : void
{

	if (empty($s_att))
	{
		$s_att_sql = 'DEFAULT';
		$in_concordance = $in_context = '0';
	}
	else
	{
		$s_att_sql = '\'' . escape_sql($s_att) . '\'';
		$in_concordance = ($in_concordance ? '1' : '0');
		$in_context     = ($in_context     ? '1' : '0');
	}

	do_sql_query("update corpus_info set 
							visualise_translate_in_concordance = $in_concordance,
							visualise_translate_in_context     = $in_context,
							visualise_translate_s_att          = $s_att_sql
						where `id` = $corpus_id");
	flush_corpus_info_caches();
}

function update_corpus_access_statement(int $corpus_id, string $new_access_statement) : void
{
/* ============================================================================================================================================================
 * NB. eventually we might evolve the access statment to something more ambitious, IE an internalised
 * licence-signup system (based on the one for BNC2014).
 *
 * This would make it easier to host corpora like this: 
		http://www.ims.uni-stuttgart.de/forschung/ressourcen/korpora/TIGERCorpus/license/htmlicense.html
 * ============================================================================================================================================================ 
 */
	$new_access_statement = escape_sql($new_access_statement);
	do_sql_query("update corpus_info set `access_statement` = '$new_access_statement' where `id` = $corpus_id");
	flush_corpus_info_caches();
}

/**
 * Updates the corpus sizes in the database.
 */
function update_corpus_size(int $corpus_id) : void
{
	$tm_table = compose_text_metadata_tablename_by_id($corpus_id);
	$ntext = get_sql_value("select count(*) from `$tm_table`");

	$info = get_corpus_info_by_id($corpus_id);
	$cqp = get_global_cqp();
	$cqp->set_corpus($info->cqp_name);
	$ntok = $cqp->get_corpus_tokens();
	do_sql_query("update `corpus_info` set `size_tokens` = $ntok, `size_texts` = $ntext where `id` = $corpus_id");
	flush_corpus_info_caches();
}

/**
 * Updates the number of word types in the corpus. (Requires freq lists to be set up, returns false if they aren't.)
 */
function update_corpus_n_types(int $corpus_id) : bool
{
	$tbl = compose_freq_corpus_component_tablename_by_id($corpus_id, 'word');
	if (0 < mysqli_num_rows(do_sql_query("show tables like '$tbl'")))
	{
		$types = get_sql_value("select count(*) from `$tbl`");
		do_sql_query("update corpus_info set size_types = $types where `id` = $corpus_id");
		flush_corpus_info_caches();
		return true;
	}
	else
		return false;
}

/**
 * Updates stored STTR (1,000-token wise) for the specified corpus.
 *
 * @param  int   $corpus_id  Corpus ID.
 * @return float             The STTR is also returned.
 */
function update_corpus_sttr(int $corpus_id) : ?float
{
	/* potentially lengthy : several seconds for just a 1 MW corpus. */
	php_execute_time_unlimit();

	$sttr = calculate_sttr(corpus_id_to_name($corpus_id), 1000);
	if (null === $sttr || (is_float($sttr) && is_nan($sttr)) )
		$sttr = 'DEFAULT';

	do_sql_query("update `corpus_info` set `sttr_1kw` = $sttr where `id` = $corpus_id");

	flush_corpus_info_caches();

	return 'DEFAULT' == $sttr ? null : $sttr;
}

/**
 * This is a function used for the upgrade to v 3.2.32. 
 */
function update_all_missing_sttr() : void
{
	$result = do_sql_query("select id, sttr_1kw from corpus_info");
	/* default value of the sttr_1kw field is 0, so we use a number close-to-but-above 0 as the comparator. */
	while ($o = mysqli_fetch_object($result))
		if (0.0001 > $o->sttr_1kw)
			update_corpus_sttr($o->id);
}




/**
 * Calculates STTR (1kw) for the word attribute for a given set of begin / end pairs
 * (or the whole corpus, if none given).
 *
 * @param  string $corpus   Name of corpus to look within.
 * @param  int    $basis    Positive integer: size of the chunks. 1 thousand tokens by default.
 * @param  array  $poslist  Array of arrays specifying the region of the corpus to be covered.
 *                          Each inner array has 2 members: [0]=>begin, [1] =>end.
 *                          This can be empty, in which case, the whole corpus is used.
 * @return float            A float: the STTR as calculated. Or null if error (such as, corpus data corrupt).
 */
function calculate_sttr(string $corpus, int $basis = 1000, array $poslist = []) : ?float
{
	global $Config;
	
	if (null === ($c_info = get_corpus_info($corpus)))
		return null;
	
	$posflag = (empty($poslist) ? '' : ' -p ');
	
	/* if the corpus is not utf8, we need to make the data utf8 for proper accent folding. */
	$iconv_in = get_corpus_iconv_filter($c_info);
	
	$command = "\"{$Config->path_to_cwb}cwb-decode\" -C $posflag  -r \"{$Config->dir->registry}\"  {$c_info->cqp_name}  -P word  ";
	
	$pipe = NULL;
	
	$proc = proc_open($command, [ ["pipe", "r"],["pipe", "w"],["pipe", "w"] ], $pipe);
	
	/* feed pairs to STDIN? */
	if (!empty($poslist))
		for($i = 0, $n = count($poslist); $i < $n; $i++)
			fputs($pipe[0], $poslist[$i][0] . ' ' . $poslist[$i][1] . "\n" );
	
	$values = [];
	$types  = [];
	$tokens = 0;
	
	/* main loop to calculate STTR. */
	while ( false !== ($line = fgets($pipe[1])) )
	{
		if ($tokens == $basis)
		{
			/* record average value for this ($basis) tokens. */
			$values[] = ((float)count($types)) / (float)$basis;
			$types = array();
			$tokens = 0;
		}
		
		$word = trim($line);
		
 		if ($iconv_in)
 			$word = iconv($iconv_in, 'UTF-8//TRANSLIT', $word);
		
		/* word attribute follows corpus-level case-sensitive / accent sensitive */
 		$word = utf8_strfold($word, $c_info->accent_sensitive, $c_info->case_sensitive);
		
		if (!isset($types[$word]))
			$types[$word] = true;
		
		$tokens++;
	}
		
	/* we chuck away anything less than 1K tokens at the end of the corpus... */
	
	foreach( [0,1,2] as $i )
		fclose($pipe[$i]);
	
	proc_close($proc);
	
	$sum_values = array_sum($values);
	$n_values = count($values);
	
	/* check for no data, and return null if that's the case. */
	if (0 == $n_values || 0.000001 >= $sum_values )
		return null;
	
	return $sum_values / (float)$n_values;
}




/**
 * Returns as integer the number of tokens in this corpus.
 */
function get_corpus_n_tokens(int $corpus_id) : int
{
	return (int)get_corpus_info_by_id($corpus_id)->size_tokens;
}

/**
 * Returns as integer the number of texts in this corpus.
 */
function get_corpus_n_texts(int $corpus_id) : int
{
	return (int)get_corpus_info_by_id($corpus_id)->size_texts;
}

/**
 * Returns as integer the number of word types in this corpus. Calculates it on the fly if not available.
 * 
 * Returns zero if the number of types cannot yet be calculated.
 */
function get_corpus_n_types(int $corpus_id) : int
{
	$c_info = get_corpus_info_by_id($corpus_id);

	if (empty($c_info->size_types))
	{
		if (!update_corpus_n_types($corpus_id))
			return 0;
		else 
			return get_corpus_n_types($corpus_id); 
	}
	else
		return $c_info->size_types;
}

/**
 * Returns as float the 1,000 token STTR of the specified corpus.
 */
function get_corpus_sttr(int $corpus_id) : float
{
	$c_info = get_corpus_info_by_id($corpus_id);
	$sttr = $c_info->sttr_1kw;
	if (empty($sttr))
		$sttr = update_corpus_sttr($corpus_id);
	return $sttr;
}



/** gets an iconv "in-tagset" to be used to convert non-UTF-8 index data to UTF-8. */
function get_corpus_iconv_filter(object $c_info) : ?string
{
	$charset  = CQP::$charset_interpreter[get_cwb_registry_charset($c_info->corpus)];
	$iconv_in = CQP::CHARSET_UTF8 != $charset ? CQP::$charset_labels_iconv[$charset] : null;

	/* we don't need to bother mapping if no folding is needed */
	if ($c_info->accent_sensitive && $c_info->case_sensitive)
		$iconv_in = null;

	return $iconv_in;
}



/**
 * Updates the cached record of the on-disk size of the CWB indexes of a corpus,
 * including the "__freq" corpus if it exists.
 *
 * Note that if the corpus is cwb-external (reliant on indexes outside CWB's own folders),
 * those indexes aren't included.
 *
 * @param  int $corpus_id  Corpus to measure.
 */
function update_corpus_index_size(int $corpus_id) : void
{
	global $Config;
	
	if (!($c = get_corpus_info_by_id($corpus_id)))
		return;
	
	$size = ($c->cwb_external ? 0 : recursive_sizeof_directory("{$Config->dir->index}/{$c->corpus}")); 
	
	if (is_dir($fdir = "{$Config->dir->index}/{$c->corpus}__freq"))
		$size += recursive_sizeof_directory($fdir);
	
	do_sql_query("update corpus_info set `size_bytes_index` = $size where `id` = $corpus_id");
	flush_corpus_info_caches();
}

/**
 * @see update_corpus_index_size() - this is the same, except for corpus frequency tables.
 */
function update_corpus_freqtable_size(int $corpus_id) : void
{
	if (!corpus_exists_by_id($corpus_id))
		return;

	$size = get_sql_table_size(compose_freqcache_text_index_tablename_by_id($corpus_id));
	foreach(list_corpus_freqtable_components($corpus_id) as $t)
		$size += get_sql_table_size($t);

	do_sql_query("update `corpus_info` set `size_bytes_freq` = $size where `id` = $corpus_id");
	flush_corpus_info_caches();
}


/**
 * Update the indexing notes field in the corpus_info table.
 * 
 * @param int   $corpus_id  Corpus to affect.
 * @param array $info       Array of strings containing messages.
 */
function update_corpus_indexing_notes(int $corpus_id, array $info) : void
{
	$txt = trim(escape_sql(implode("\n", $info)));

	if (!empty($txt))
	{
		do_sql_query("update corpus_info set `indexing_notes` = '$txt' where `id` = $corpus_id");
		flush_corpus_info_caches();
	}
}

/** Like update_corpus_indexing_notes(), but appends rather than replacing in full. */
function append_to_corpus_indexing_notes(int $corpus_id, array $new_notes) : void
{
	$curr = get_sql_value("select indexing_notes from corpus_info where id = $corpus_id");
	$repl = $curr . "\n" . trim(implode("\n", $new_notes));
	$repl = escape_sql($repl);

	if (!empty($repl))
	{
		do_sql_query("update corpus_info set `indexing_notes` = '$repl' where `id` = $corpus_id");
		flush_corpus_info_caches();
	}
}






/*
 * ======================
 * CORPUS SETUP FUNCTIONS
 * ======================
 */

/**
 * Get an SQL statement for the insertion of an annotation (p-att) into the database.
 * 
 * @param  string $corpus
 * @param  string $handle
 * @param  string $description
 * @param  string $tagset
 * @param  string $url
 * @param  int    $order
 * @param  bool   $ft_required
 * @param  bool   $accent_sensitive
 * @param  bool   $case_sensitive
 * @param  bool   $is_feature_set
 * @return string                    SQL statement.
 */
function sql_for_p_att_insert(
		string $corpus, 
		string $handle, 
		string $description, 
		string $tagset, 
		string $url, 
		int    $order,
		bool   $ft_required, 
		bool   $accent_sensitive, 
		bool   $case_sensitive, 
		bool   $is_feature_set
		) : string
{
	$corpus      = escape_sql($corpus);
	$handle      = escape_sql($handle);
	$description = escape_sql($description);
	$tagset      = escape_sql($tagset);
	$url         = escape_sql($url);
	
	$fr = $ft_required      ? '1' : '0';
	$as = $accent_sensitive ? '1' : '0';
	$cs = $case_sensitive   ? '1' : '0';
	$if = $is_feature_set   ? '1' : '0';
	
	/* note this necessitates the insert into corpus_info comes BEFORE these */
	$corpus_id_subq = "(select id from corpus_info where corpus='$corpus')";
	
	return "insert into annotation_info
				(corpus_id,        handle,           description,    tagset,   order_of_att, external_url, 
				 ft_required, accent_sensitive, case_sensitive, is_feature_set           ) 
					values 
				($corpus_id_subq, '$handle',        '$description', '$tagset', $order,       '$url',
				 $fr,         $as,              $cs,            $if                      )"
		;
}






/**
 * Get an SQL statement for the insertion of an XML element/attribute (s-att) into the database.
 * 
 * @param  string $corpus
 * @param  string $handle
 * @param  string $att_family     For an element, same as handle.
 * @param  string $description
 * @param  int    $datatype       One of the DATATYPE constants.
 * @return string                 SQL statement.
 */
function sql_for_s_att_insert(string $corpus, string $handle, string $att_family, string $description, int $datatype) : string 
{
	$corpus     = escape_sql($corpus);
	$handle     = escape_sql($handle);
	$att_family = escape_sql($att_family);
	
	return "insert into xml_info
			(  corpus,    handle,    att_family,    description,   datatype ) 
				values 
			('$corpus', '$handle', '$att_family', '$description', $datatype )"
		;
}

/**
 * This function, for admin use only, updates the text metadata of the corpus with begin and end 
 * positions for each text, acquired from CQP; needs running on setup.
 * 
 * It also sets wordcount totals in the main corpus_info.
 */
function populate_corpus_cqp_positions(int $corpus_id) : void
{
	global $User;
	
	if (!($c_info = get_corpus_info_by_id($corpus_id)))
		return;
	
	if (!$User->is_admin_or_owner($c_info->corpus))
		exiterror("You do not have permission to perform that action.");
	
	$sql_types = get_sql_type_definitions();
	
	$cqp = get_global_cqp();
	
	$cqp->set_corpus($c_info->cqp_name);
	$cqp->execute("A = <text> [] expand to text");
	$lines = $cqp->execute("tabulate A match, matchend, match text_id");
	
	/* algorithm suggested by K. Rothenhäusler provides high-speed by using a temp table to collect the positions. */
	$temp_table = compose_sql_temp_tablename();
	drop_sql_table($temp_table);
	
	do_sql_query("create table `$temp_table` (
						`text_id`    {$sql_types['type_handle_key']->item_id},
						`cpos_begin` {$sql_types['type_n_cpos_bytes']},
						`cpos_end`   {$sql_types['type_n_cpos_bytes']},
						primary key  (`text_id`)
					) ");
	
	/* get a last-key so we know when the loop is about to end... */
	$last_key = array_key_last($lines);
	
	$insert_values = array();
	
	/* it's a lot of updates! */
	begin_sql_transaction();
	
	foreach ($lines as $k=>$line)
	{
		list($begin, $end, $id) = explode("\t", trim($line, "\r\n"));
		$insert_values[] = "('$id',$begin,$end)";
		if (0 == (count($insert_values) % 10000) || $last_key == $k)
		{
			do_sql_transaction_query("insert into `$temp_table` (`text_id`, `cpos_begin`, `cpos_end`) VALUES " . implode(",", $insert_values));
			$insert_values = array();
		}
	}
	
	commit_sql_transaction();
	
	
	$tm_table = compose_text_metadata_tablename_by_id($c_info->id);
	
	begin_sql_transaction();
	
	do_sql_transaction_query("update `$tm_table` inner join `$temp_table`
								on   `$tm_table`.text_id    = `$temp_table`.text_id
								set  `$tm_table`.cpos_begin = `$temp_table`.cpos_begin,
									 `$tm_table`.cpos_end   = `$temp_table`.cpos_end");
	
	/* update word counts for each text */
	do_sql_transaction_query("update `$tm_table` set `n_tokens` = `cpos_end` - `cpos_begin` + 1");
	
	commit_sql_transaction();
	
	drop_sql_table($temp_table);
	
	/* finally, let's use the just-generated data to sort out the corpus sizes. */
	update_corpus_size($c_info->id);
}


function corpus_cqp_positions_are_populated(int $corpus_id) : bool
{
	$tm_table = compose_text_metadata_tablename_by_id($corpus_id);
	
	$n_total     = get_sql_value("select count(*) from `$tm_table`");
	$n_populated = get_sql_value("select count(*) from `$tm_table` where `n_tokens` > 0");
	
	return $n_total == $n_populated;
}



/**
 * Groups together the function calls needed for auto-setup of freqlist 
 * after the installation of a text metadata table.
 * 
 * Not suitable for use with REALLY big corpora of course!
 */
function setup_all_corpus_freqlist_data(string $corpus) : void
{
	squawk("$corpus: About to start running auto-pre-setup functions");
	
	$corpus_id = corpus_name_to_id($corpus);
	
	/* do unconditionally */
	populate_corpus_cqp_positions($corpus_id);
	
	/* if there are any classifications... */
	if (0 < count_sql_results("select handle from `text_metadata_fields` where `corpus_id` = $corpus_id and `datatype` = " . METADATA_TYPE_CLASSIFICATION))
		populate_text_category_sizes($corpus_id);
	
	/* if there is more than one text ... */
	$n = get_sql_value("select size_texts from corpus_info where id = $corpus_id");
	/* get_corpus_n_texts() uses the object; we recalculate here, because the number could have changed from 0. */
	if ($n > 1)
		make_cwb_freqcache($corpus);
	
	/* do unconditionally */
	make_freqtables_for_corpus($corpus);
	
	squawk("$corpus: Auto-freqlist functions complete.");
}



/**
 * Main corpus-deletion function.
 * 
 * The order of installation is WEB SYMLINK -- MYSQL -- CWB.
 * 
 * So, the order of deletion is:
 * 
 * (1) delete CWB - depends on both settings file and DB entry.
 * (2) delete SQL - does not depend on CWB still being present
 * (3) delete the web directory symlink.
 */
function delete_corpus_from_cqpweb(string $corpus) : void
{
	if (!($info = get_corpus_info($corpus, false)))
		exiterror('Cannot delete: Master database entry for corpus [' . $corpus . '] is not present.' . "\n"
			. 'This can happen if the corpus information in the database has been incorrectly inserted or '
			. 'incompletely deleted. You must delete the CWB data files and any other database references manually.'
			);
	
	/* do we also want to delete the CWB data? */
	$also_delete_cwb = !$info->cwb_external;
	
	
	/* first off: delete dependent data that requires the CWB index to be in place. 
	 * This means Subcorpora! Two sorts to delete:
	 * (1) last restrictions (has no cpos file, so we can directly delete the database entry here), and then
	 * (2) all others (may have cpos file, so we must use the subcorpus object).
	 */
	do_sql_query("delete from saved_subcorpora where corpus_id = $info->id and savename = '--last_restrictions'");
	$result = do_sql_query("select * from saved_subcorpora where corpus_id = $info->id");
	while ($sc = Subcorpus::new_from_db_result($result))
		$sc->delete();
	
	$regfile = standard_corpus_reg_path($info->handle);
	$datadir = standard_corpus_index_path($info->handle);
	
	/* if they exist, delete the CWB registry and data for his corpus's __freq */
	if (file_exists("{$regfile}__freq"))
		unlink("{$regfile}__freq");
	recursive_delete_directory("{$datadir}__freq");
	/* 
	 * note, __freq deletion is not conditional on cwb_external -> also_delete_cwb
	 * because __freq corpora are ALWAYS created by CQPweb itself.
	 * 
	 * But the next deletion, of the main corpus CWB data, IS so conditioned.
	 *
	 * What this implies is that a registry file / data WON'T be deleted 
	 * unless CQPweb created them in the first place -- even if they are in
	 * the CQPweb standard registry / data locations.
	 */
	if ($also_delete_cwb)
	{
		/* delete the CWB registry and data */
		if (file_exists($regfile))
			unlink($regfile);
		recursive_delete_directory($datadir);
	}
	
	/* CWB data now clean: on to the MySQL database. All these queries are "safe":
	 * they will run OK even if some of the expected data has already been deleted. */
	
	/* unassociate plugins, etc. */
	
	deactivate_all_plugins_for_corpus($info->id);
	
	/* delete all saved restrictions, saved queries, saved frequency tables, and saved dbs associated with this corpus */
	
	uncache_restrictions_by_corpus($info->id);
	
	uncache_freqtables_by_corpus($info->id);
	
	uncache_queries_by_corpus($info->id);
	
	uncache_dbs_by_corpus($info->id);
	
	/* delete main frequency tables */
	delete_corpus_freqtable($info->id);
	
	/* delete CWB freq-index table */
	drop_sql_table(compose_freqcache_text_index_tablename_by_id($info->id));
	
	/* clear the text metadata */
	delete_text_metadata_table($info->id);
	
	/* clear the annotation metadata */
	do_sql_query("delete from `annotation_info` where `corpus_id` = {$info->id}");
	
	/* clear any xml-idlink metadata */
	foreach(get_all_xml_info($info->handle) as $x)
		if (METADATA_TYPE_IDLINK == $x->datatype)
			delete_xml_idlink($info->handle, $x->handle);
	
	/* clear the XML metadata */
	delete_xml_info_for($info->handle);
	
	/* delete the variable metadata */
	do_sql_query("delete from `corpus_metadata_variable` where `corpus_id` = $info->id");
	
	/* corpus_info is the master entry, so we have left it till last. */
	do_sql_query("delete from `corpus_info` where `id` = $info->id");
	flush_corpus_info_caches();
	
	/* sql cleanup is now complete */
	
	/* NOTE, this order of operations means it is possible - if a failure happens at 
	 * the right point - for the web entry to exist, but for the interface not to know
	 * about it (because there is no "master entry" in the MySQL corpus_info table).
	 * 
	 * This is low risk - a leftover symlink should not be so very problematic. 
	 */
	
	/* SO FINALLY: delete the web "directory" (actually a symlink to ../exe) */
	if (!empty($info->owner))
		$weblink = get_user_corpus_web_path($info->id, $info->owner);
	else
		$weblink = "../{$info->handle}";
	if (is_link($weblink))
		unlink($weblink); 
}




/*
 * ==========================
 * CORPUS ALIGNMENT FUNCTIONS
 * ==========================
 */




/**
 * Gets an associative array (corpus/att handle --> description) of a-attributes
 * belonging to the specified corpus.
 * 
 * An a-attribute has no separate "description" field: it is drawn from the 
 * corpus info of the target corpus of the a-attribute. Likeiwse the string handle.
 * 
 * If there are no a-attributes on this corpus, an empty array is returned.
 * 
 * @param string $corpus  The corpus whose a-attributes are to be returned.
 */
function list_corpus_alignments(string $corpus_id) : array 
{
	return list_sql_values_as_map("select 
										`alignment_info`.`target_id`, 
										`corpus_info`.`corpus` as `handle`, 
										`corpus_info`.`title`  as `description` 
									from  `alignment_info` 
										left join `corpus_info` 
										on `alignment_info`.`target_id` = `corpus_info`.`id`
									where  `alignment_info`.`corpus_id` = $corpus_id"
			, 'handle', 'description');
}



/**
 * Checks the global user's permissions on a set of available alignment permissions.
 * 
 * Removes any that the User does not have at least restricted-level access to.
 * 
 * @param  array $alignments  An array of alignment handle=>title pairs as returned by list_corpus_alignments()
 * @return array              Copy of input array, with any no-permission corpora deleted. 
 *                            (This may be an empty array.)
 */
function check_alignment_permissions(array $alignments) : array
{
	global $User;


	if ($User->is_admin())
		/* little shortcut since the admin user can always access everything. */
		return $alignments;
	else
	{
		$seek_permissions = array(PRIVILEGE_TYPE_CORPUS_FULL,PRIVILEGE_TYPE_CORPUS_NORMAL,PRIVILEGE_TYPE_CORPUS_RESTRICTED);

		$allowed_alignments = array();

		foreach ($alignments as $aligned_corpus => $desc)
		{
			foreach($User->privileges as $p)
			{
				/* check permission type FIRST to short-circuit use of in-array on non-array scope object */ 
				if (in_array($p->type, $seek_permissions) && in_array($aligned_corpus, $p->scope_object))
				{
					$allowed_alignments[$aligned_corpus] = $desc;
					break;
				}
			}
		}

		return $allowed_alignments;
	}
}




/*
 * ====================================
 * CWB-UTIL AND INDEX-RELATED FUNCTIONS
 * ====================================
 */


function standard_corpus_index_path(string $corpus) : string
{
	global $Config;
	return "{$Config->dir->index}/$corpus";
}


function standard_corpus_reg_path(string $corpus) : string
{
	global $Config;
	return "{$Config->dir->registry}/$corpus";
}


/**
 * Function maker: returns a line-filter closure for data from cwb (esp. cwb-decode). 
 * 
 * @param  int  $charset          Charset constant (CQP::charset_SUMMAT).
 * @param  bool $needs_trim
 * @param  bool $diac_sens
 * @param  bool $case_sens
 */
function cwb_data_filter_factory(int $charset, bool $needs_trim, bool $diac_sens, bool $case_sens) : callable
{
	$iconv_in = CQP::CHARSET_UTF8 != $charset ? CQP::$charset_labels_iconv[$charset] : false;

	if ($diac_sens && $case_sens)
		return function ($line) use ($iconv_in, $needs_trim) 
		{
			if ($needs_trim)
				$s = trim($line);
			else
				$s = $line;
			if ($iconv_in)
				return iconv($iconv_in, 'UTF-8//TRANSLIT', $s);
			/* no need for folding when we KNOW in advance we are sensitive to both case and diac. */
		};
	else
		return function ($line) use ($iconv_in, $needs_trim, $diac_sens, $case_sens) 
		{
			if ($needs_trim)
				$s = trim($line);
			else
				$s = $line;
			if ($iconv_in)
				$s = iconv($iconv_in, 'UTF-8//TRANSLIT', $s);
			return utf8_strfold($s, $diac_sens, $case_sens);
		};
}




/**
 * Gets a path to the index directory of the specified corpus; 
 * this will be within CQPweb's datadir, unless the corpus is flagegd as cwb_external.
 * In the latter case, if the HOME folder can't be found from the registry file,
 * then this function aborts.
 * 
 * Failure to find a path also casues an abort!
 * 
 * @param  string  $corpus            Corpus to inquire about. 
 * @param  bool    $assert_writeable  If true, the function will abort if the directory 
 *                                    cannot be written to. Defaults false.
 * @return string                     A string containing the directory to write to;
 *                                    CQPweb aborts if the directory cannot be found. 
 */
function get_corpus_index_directory(string $corpus, bool $assert_writeable = false) : string
{
	if (!($c_info = get_corpus_info($corpus)))
		exiterror("Corpus '$corpus': Cannot get index directory for non-existent corpus. ");
	
	if ($c_info->cwb_external)
	{
		/* parse the reg file to find out where the data is */
		
		$regdata = read_cwb_registry_file($corpus);
		
		$m = null;
		
		if (preg_match('/^HOME\s+"(.*?)"\s*$/m', $regdata, $m) || preg_match('/^HOME\s+(.*?)\s*$/m', $regdata, $m))
			$path = trim($m[1]);
		else
			exiterror("CWB external corpus: could not find HOME directory in the registry file.");
	}
	else
		$path = standard_corpus_index_path($corpus);
	
	if ($assert_writeable && !is_writeable($path))
		exiterror("Corpus '$corpus': index data directory is not writeable for CQPweb.");
	
	return $path;
}



/**
 * Create the shell command for running cwb-encode to create a new corpus.
 * 
 * @param  string $corpus         Lowercase form of corpus handle.
 * @param  string $charset        Character set (using CWB string specifier, e.g. 'utf8', 'arabic').
 * @param  string $datadir        Where to save the corpus data files.
 * @param  array  $filespec       An array of file paths; will be shellarg-escaped.
 * @param  array  $p_spec         Array of p-attribute handles. Those meant to be feature sets should already be suffixed with '/'.
 * @param  array  $s_spec         Array of s-attribute specs. They need to have all their value-attributes included.
 * @param  bool   $s_autonull     If true, adds the -9 "auto-null" option that skips unknown XML tags (rather than treating as a token literal).
 * @param  array  $error_message  Out param: reference to array of error messages. If the func returns false, a message will be appended here.
 * @return string                 Command to run cwb-encode with exec(). Or, false in case of a problem.
 */
function cwb_encode_new_corpus_command(
		string $corpus, 
		string $charset, 
		string $datadir, 
		array  $filespec, 
		array  $p_spec, 
		array  $s_spec, 
		bool   $s_autonull, 
		array &$error_message = []
		) : string
{
	global $Config;
	
	if (!handle_check_for_registry($corpus, HANDLE_MAX_CORPUS))
	{
		$error_message[] = "Bad corpus handle: $corpus; could not create encode command.";
		return false;
	}
	
	$charset = strtolower($charset);
	if (is_null(CQP::translate_corpus_charset_to_iconv($charset)))
	{
		$error_message[] = "Bad charset: $charset; could not create encode command.";
		return false;
	}
	
	if (!(is_dir($datadir) && is_writeable($datadir)))
	{
		$error_message[] = "$datadir is not a writeable directory; cannot create encode command.";
		return false;
	}
	$qdatadir = escapeshellarg($datadir);
	
	$encode_command = "{$Config->path_to_cwb}cwb-encode -xsB -c $charset -d $qdatadir";
	/* note, it might well be useful to have the -v option activated along with -xsB to get the final
	   message on corpus size, but unfortunately we'd also get the incremental messages every 15K tokens. */
	
	foreach($filespec as $f)
		$encode_command .= ' -f ' . escapeshellarg($f);
	
	$encode_command .= ' -R ' . escapeshellarg(standard_corpus_reg_path($corpus));
	
	if ($s_autonull)
		$encode_command .= ' -9 ';
	
	foreach($p_spec as $p)
		if ('word' != $p)
			$encode_command .= ' -P '. $p;
	foreach($s_spec as $s)
		$encode_command .= ' -S '. $s;
	
	$encode_command .= ' 2>&1';
	/* NB the 2>&1 works on BOTH Win32 AND Unix */
	
	return $encode_command;
}


/**
 * Run the two compression steps for a corpus (huffcode, compress-rdx)
 * and delete the uncompressed files.
 * 
 * @param  string $CORPUS             CQP name of a corpus (ie the uppercase format)
 * @param  array  $lines_of_output    Out parameter: preserved output (minus deletable file lines).
 * @return bool                       True for all OK; else false.
 */
function cwb_compress_corpus_index(string $CORPUS, array &$lines_of_output = []) : bool
{
	global $Config;
	
	$compression_output = array();
	
	foreach (['cwb-huffcode','cwb-compress-rdx'] as $prog)
	{
		$exit_status_from_cwb = 0;
		$compression_output[] = $compress_command = "{$Config->path_to_cwb}$prog -r \"{$Config->dir->registry}\" -A $CORPUS 2>&1";
		exec($compress_command, $compression_output, $exit_status_from_cwb);
		if ($exit_status_from_cwb != 0)
		{
			$compression_output[] = "$prog reported an error! Corpus index compression aborted.";
			return false;
		}
		$compression_output = delete_cwb_uncompressed_data($compression_output);
	}
	
	$lines_of_output = array_merge($lines_of_output, $compression_output);
	
	return true;
}


/**
 * Gets the corpus charset from the corpus's registry.
 * 
 * @param  string $corpus  Handle of corpus.
 * @return string          The character set (verbatim as in registry file).
 */
function get_cwb_registry_charset(string $corpus) : string
{
	$m = null;
	
	if (false === ($regdata = read_cwb_registry_file($corpus)))
		exiterror("Invalid corpus specified for registry read");
	
	if (!preg_match('/##::\s+charset\s*=\s*"(\w+)"/', $regdata, $m))
		exiterror("Could not parse charset from registry file for $corpus!!");
	else
		return $m[1];
}


/**
 * Deletes CWB corpus uncompressed data files that have been declared no longer needed.
 * 
 * Pass this function an array of CWB corpus-setup program output lines, and any file
 * that is declared deletable will be deleted, if possible.
 * 
 * @param  array $messages  Array of lines of cwb-huffcode or cwb-compress-rdx output (collected by exec function or otherwise).
 * @return array            Same array, but with the "delete-this-file" instructions removed. 
 */
function delete_cwb_uncompressed_data(array $messages) : array
{
	$m = null;
	
	foreach ($messages as $k => $line)
		if (0 < preg_match('/!! You can delete the file <(.*)> now/', $line, $m))
			if (is_file($m[1]))
				if (unlink($m[1]))
					unset($messages[$k]);
	return array_values($messages);
}

/**
 * @param int    $corpus_id
 * @param string $corpus_dir   The name of the folder within the index data folder where we are looking. 
 * @param string $file
 */
function delete_stray_cwb_uncompressed_file(int $corpus_id, string $corpus_dir, string $file) : void
{
	global $Config;
	
	/* we control all "__freq" corpora. */
	// TODO php 8
	// if (str_ends_with($corpus_dir, '__freq'))
	$in_freq = (bool)preg_match('/__freq$/', $corpus_dir);
	
	/* don't allow files outside CQPweb's control to be treated as "stray" */
	if (!$in_freq)
		if (get_corpus_info_by_id($corpus_id)->cwb_external)
			return;
	
	/* note this could include externally-indexed data directories 
	 * that are not under CQPweb control if they were placed in the main index-directory;
	 * that's why we check for $in_freq! */
	$dir = $Config->dir->index . '/' . $corpus_dir;
	
	if (!is_dir($dir))
		return;
	
	$path = "$dir/$file";
	
	if (is_file($path) && is_writeable($path))
		unlink($path);
}


/**
 * Utility function; many funcs currently have code to read a registry file,
 * over time replace them with calls to this.
 *
 * (this is a registry file WITHIN CQPweb's own reg directory... not elsewhere.)
 *
 * @param  string       $corpus  Handle of corpus.
 * @return bool|string           String containing the contents of the registry file,
 *                               or boolean false if the file could not be found.
 *                               (Convention like file_get_contents).
 */
function read_cwb_registry_file(string $corpus) /*: bool|string *//* : string */ //TODO php 8
{
	$path = standard_corpus_reg_path($corpus);

	if (!file_exists($path))
		return false;
	else
		return file_get_contents($path);
}


/**
 * Utility function, many funcs currently have code to write a registry file, 
 * over time replace them with calls to this.
 * 
 * (this is a registry file WITHIN CQPweb's own reg directory... not elsewhere.)
 * 
 * @param  string $corpus   Name of corpus.
 * @param  string $regdata  Full contents of the file to write.
 * @return bool             True iff file was successfully written.
 */
function write_cwb_registry_file(string $corpus, string $regdata) : bool
{
	$path = standard_corpus_reg_path($corpus);
	return (false !== file_put_contents($path, $regdata));
}



/**
 * Get the output of cwb-describe-corpus for a given corpus.
 * 
 * The corpus's registry file must be in the usual CQPweb registry directory. 
 * 
 * @param  string $corpus_cqp_handle  Uppercase handle for the corpus, as used in CQP.
 * @return string                     Single string containing the textual output from cwb-describe-corpus.
 */
function get_cwb_describe_corpus(string $corpus_cqp_handle) : string
{
	global $Config;
	
	if (! preg_match('/^[A-Z0-9_]+$/', $corpus_cqp_handle))
		exiterror("Invalid CQP corpus name used with cwb-describe-corpus!!");
	
	$op = array();
	$reg_path = escapeshellarg($Config->dir->registry);
	exec("{$Config->path_to_cwb}cwb-describe-corpus -s -r $reg_path " . $corpus_cqp_handle, $op);
	return implode(PHP_EOL, $op);
}



function list_corpus_p_attributes_from_cwb_registry(string $corpus) : array
{
	$m = null;
	if (0 < preg_match_all("/ATTRIBUTE\s+(\w+)\b/", read_cwb_registry_file($corpus), $m, PREG_PATTERN_ORDER))
		return $m[1];
	else
		return [];
}




/*
 * ====================================
 * STTR / AVGWDLEN by text calculations 
 * ====================================
 */



/**
 * Calculates the STTR (by $basis) for each text in the given corpus.
 * 
 * @param  int    $corpus_id        Corpus to analyse.
 * @param  int    $basis            N of tokens for each TTR calculation.
 * @param  array  $text_list        If supplied, only the texts specified in the list will get their STTRs 
 *                                  calculated. If omitted, or an empty value passed, all texts will be
 *                                  in the array returned.
 * @return array                    Array mapping text ID to STTR. Or, null for error.
 */
function calculate_text_sttrs(int $corpus_id, int $basis, ?array $text_list = null) : ?array
{
	$m = null;
	
	global $Config;
	
	$f_basis = (float)$basis;
	
	if (!($c_info = get_corpus_info_by_id($corpus_id)))
		return null;
	
	/* if the corpus is not utf8, we need to make the data utf8 for proper accent folding. */
	$iconv_in = get_corpus_iconv_filter($c_info);
	
	$command = "\"{$Config->path_to_cwb}cwb-decode\" -C  -r \"{$Config->dir->registry}\" {$c_info->cqp_name} -P word -S text_id "; 
	
	$src = popen($command, 'r');
	
	$outcomes = array();
	
	$values = [];
	$types  = [];
	$tokens = 0;
	$store  = true;
	
	$present_text_id = '';
	
	/* main loop to calculate STTR. */
	while (false !== ($line = fgets($src)))
	{
		if ('<'== $line[0])
		{
			if (preg_match('/^<text_id (\w+)>/', $line, $m))
			{
				/* end of prev text, start of new one */
				if ($store && !empty($present_text_id))
					$outcomes[$present_text_id] = empty($values) ? 0.0 : array_sum($values)/count($values);
				/* we chuck away anything less than (basis) words at the end of a given text... */
				/* texts shorter than the basis get an STTR of zero (a decision we might review later). */
				
				$present_text_id = $m[1];
				
				/* whether we just stored a value or not we need to reset the storage */
				$values = array();
				$types = array();
				$tokens = 0;
				$store = true;
				if (!empty($text_list) && !in_array($present_text_id, $text_list))
					$store = false;  /* unwanted text: skip */
			}
			/* otherwise it's likely just </text> */
		}
		else if ($store)
		{
			/* it's a token */
			
			/* check if we need to store a value and restart */
			if ($tokens == $basis)
			{
				/* record average value for this thousand tokens. */
				$values[] = count($types) / $f_basis;
				$types    = array();
				$tokens   = 0;
			}
			
			$word = trim($line);
			if ($iconv_in)
				$word = iconv($iconv_in, 'UTF-8//TRANSLIT', $word);
			$word = utf8_strfold($word,  $c_info->accent_sensitive, $c_info->case_sensitive);
			
			if (!isset($types[$word] ))
				$types[$word] = true;
			
			$tokens++;
		}
		/* else, nothing, because it's a token while $store is off. */
	}
	
	/* handle final set of values not dealt with yet */
	if ($store && !empty($present_text_id))
		$outcomes[$present_text_id] = empty($values) ? 0.0 : array_sum($values)/count($values);
	/* same code as for "start of new text" within the loop */
	
	ksort($outcomes);
	
	return $outcomes;
}


/**
 * 
 * Calculates the AvgWdLen for each text in the given corpus.
 * 
 * @param  int    $corpus_id        Corpus to analyse.
 * @param  bool   $clean_only       If true, only tokens whose form is a "clean" word will be included.
 *                                  "Clean" is here defined in terms of the "cleanup" option of
 *                                  cwb-scan-corpus, i.e. "A regular word consists only of one or more hyphen-connected 
 *                                  components, each of which is made up of either all letters or all digits, 
 *                                  and does not start or end with a hyphen."
 * @param  array  $text_list        If supplied, only the texts specified in the list will get their AvgWdLen 
 *                                  calculated. If omitted, or an empty value passed, all texts will be
 *                                  in the array returned.
 * @return array                    Array mapping text ID to avg wd length. Or, null for error.
 */
function calculate_text_avgwdlens(int $corpus_id, bool $clean_only, ?array $text_list = []) : ?array
{
	/* note:a lot of code is duplicated here across this func & the STTR func (and, likewise, the corpus STTR func).
	 * everything works the same way, except the actual calc'ing.
	 * So, perhaps at a later point we could factor it out.
	 */
	
	/*
	 * Note. This calculates a len in terms of char count... does this need scaling? check Biber.
	 */
	
	global $Config;
	
	$m = null;
	
	if (!($c_info = get_corpus_info_by_id($corpus_id)))
		return null;
	
	$command = "\"{$Config->path_to_cwb}cwb-decode\" -C  -r \"{$Config->dir->registry}\" {$c_info->cqp_name} -P word -S text_id "; 

	$src = popen($command, 'r');
	
	$outcomes = array();
	
	$len_sum = 0;
	$tokens = 0;
	$store = true;
	
	$present_text_id = '';
	
	/* main loop to calculate STTR. */
	while ( false !== ($line = fgets($src)) )
	{
		if ('<'== $line[0])
		{
			/* it's a bit of XML */
			if (preg_match('/^<text_id (\w+)>/', $line, $m))
			{
				/* end of prev text, start of new one */
				if ($store && !empty($present_text_id))
					$outcomes[$present_text_id] = (float)$len_sum / (float)$tokens;
				
				$present_text_id = $m[1];
				
				/* whether we just stored a value or not we need to reset the storage */
				$len_sum = 0;
				$tokens = 0;
				$store = true;
				if (in_array($present_text_id, $text_list))
					$store = false;  /* unwanted text: skip */
			}
			/* otherwise it's likely just </text> */
		}
		else if ($store)
		{
			/* it's a token */
			$word = trim($line);
			
			if ($clean_only)
				if (!preg_match(CQP_INTERFACE_CLEAN_WORD_REGEX, $word))
					continue;
			
			$len = mb_strlen($word, 'UTF-8');
			$len_sum += $len;
// 			if ($len > $len_max)
// 				$len_max = $len;
			
			$tokens++;
		}
		/* else, nothing, because it's a token while $store is off. */
	}
	
	/* change each avg word length to a fraction of the range from min to max. */
// 	$len_max = max($outcomes);
// 	$len_min = min($outcomes);
// 	$diff = $len_max - $len_min;
// 	foreach($outcomes as &$o)
// 		$o = ($o-$len_min)/$diff;

// this means word len is the only feature not between 0 and 1.

flaunt($outcomes); if (empty($outcomes)) {exiterror("bust!");}
	ksort($outcomes);

	return $outcomes;
}

