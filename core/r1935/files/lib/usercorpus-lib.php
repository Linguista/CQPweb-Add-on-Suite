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
 * This file contains functions related to user corpora.
 */


/** Check whether the specified user owns the given corpus. */
function user_owns_corpus(string $username, string $corpus) : bool
{
	if ($c = get_corpus_info($corpus))
		if ($username == $c->owner)
			return true;
	return false;
}


/** 
 * Returns a list of user corpora (referred to by the corpus name strings), as a flat array.
 * If a username is supplied, only that user's corpora will be returned.
 * 
 * @see list_corpora()
 * @return  array         Flat array, sorted by value (the corpus handles).
 */
function list_user_corpora(string $username = '', bool $only_visible = true) : array
{
	$where = (empty($username) ? ' where `owner` IS NOT NULL ' : " where `owner` = '" . escape_sql($username) . "'");
	$and = $only_visible ? ' and `visible` != 0' : '';
	return list_sql_values("select `corpus` from `corpus_info` $where $and order by `corpus` asc");
}


/** 
 * Returns a list of user corpora as a hash (keys = handles, values = titles). 
 * If a username is supplied, only that user's corpora will be returned.
 * 
 * @see list_corpora_with_titles()
 * @return  array    Associative array, sorted by value.
 */
function list_user_corpora_with_titles(string $username = '', bool $only_visible = true) : array
{
	$where = (empty($username) ? ' where `owner` IS NOT NULL ' : " where `owner` = '" . escape_sql($username) . "'");
	$and = $only_visible ? ' and `visible` != 0' : '';
	return list_sql_values_as_map("select corpus, title from corpus_info $where $and order by title asc", 'corpus', 'title');
}


/**
 * Gets an array of corpus_info objects for user corpora. 
 * The array keys are the corpus handles. 
 * The array is sorted by these keys.
 * 
 * If a username is specified, only that user's corpora will be returned. 
 * 
 * @see get_all_corpora_info()
 */
function get_all_user_corpora_info(string $username = '', bool $only_visible = false) : array
{
	$where = (empty($username) ? ' where `owner` IS NOT NULL ' : " where `owner` = '" . escape_sql($username) . "'");
	$and = $only_visible ? ' and `visible` != 0' : '';
// 	return get_all_sql_objects("select * from corpus_info $where $and order by corpus asc", "corpus");

// temp bodge to make handle work as well. 
	$arr = [];
	foreach(get_all_sql_objects("select * from corpus_info $where $and order by corpus asc") as $o)
	{
		if (isset($o->corpus))
			$o->handle = $o->corpus;
		else if (isset($o->handle))
			$o->corpus = $o->handle;

		$arr[$o->handle] = $o;
	}
	return $arr;
// end temp bodge.
}




/**
 * Gets the (web or filesystem) path of a user-corpus symlink container directory. (In the web tree.) 
 * Creates it if it doesn't exist. It is relative to the current script, so if we're 
 * RUN_LOCATION_MAINHOME, it won't start in '..'.
 * 
 * @param  string $username   Username; if empty, the current user is used.
 * @return string             Path to the directory. null if no username given or currently logged in.
 *                            Path DOES NOT end in '/'.
 */
function get_user_corpus_web_directory(?string $username = null) : ?string // TODO change to user_id
{
	global $Config;

	/* cached because of the multiple checks on the filesystem used in asserting the directory. */
	static $cache = [];

	user_name_to_id($username); /* to assure validity */

	if (empty($username))
	{
		global $User;
		if (!$User->logged_in)
			return null;
		else
			$username = $User->username;
	}

	if (isset($cache[$username]))
		return $cache[$username];

	$dir = (RUN_LOCATION_MAINHOME == $Config->run_location ? 'usr/' : '../usr/');

	/* in case there are too many users, we separate them by hex code of BYTE 1 of username. */
	$dir .= sprintf("%02x/", ord($username[0]));
	if (!is_dir($dir))
		mkdir($dir, 0775);
	/* block access to the listing */
	if (!file_exists("{$dir}index.php"))
		file_put_contents("{$dir}index.php", "<?php exit(1);\n");

	/* and now assert the directory itself. */
	$dir .= $username . '/';
	if (!is_dir($dir))
		mkdir($dir, 0775);
	if (!file_exists("{$dir}index.php"))
		file_put_contents("{$dir}index.php", "<?php exit(1);\n");

	return ( $cache[$username] = $dir );
}


function delete_user_corpus_web_directory(string $username) : void
{
	global $User;
	
	if ( !($User->is_admin() || $User->username == $username) )
		return;
	
	if (!($path = get_user_corpus_web_directory($username)))
		return;
	
	recursive_delete_directory($path);
}

/** Get the web directory path of a particlar user corpus. Note the parameters (the corpus and its owner) are technically redundant. Maybe this should be fixed at soem point.*/
function get_user_corpus_web_path(int $corpus_id, string $username) : string
{
	return get_user_corpus_web_directory($username) . make_user_corpus_handle($corpus_id);
}



/**
 * The user corpus name is a direct function of its ID. 
 * 
 * @param  int    $id  Integer ID of the corpus.
 * @return string      Corpus handle.
 */
function make_user_corpus_handle(int $id) : string
{
	return sprintf("_%05x", $id);
}



/** For a given installer plugin, says how many tokens the user can install in a single corpus. */
function get_corpus_installer_privilege_tokens(int $plugin_id, string $username) : int
{
	$max = -1;
	foreach (get_collected_user_privileges($username) as $p)
		if (PRIVILEGE_TYPE_INSTALL_CORPUS == $p->type && $plugin_id == $p->scope_object->plugin_id)
			if ($p->scope_object->max_tokens > $max)
				$max = $p->scope_object->max_tokens;
	return $max;
}



/**
 * Delete a user-owned corpus. 
 * 
 * @param  int  $corpus_id  Integer ID of the corpus to delete. 
 * @return bool             True for success.
 */
function delete_user_corpus(int $corpus_id) : bool
{
	global $User;
	
	$corpus = corpus_id_to_name($corpus_id);
	
	/* only admin or the owner can delete a user corpus */
	if (!$User->is_admin_or_owner($corpus))
		return false;
	
	revoke_all_access_to_user_corpus($corpus_id);
	
	delete_corpus_from_cqpweb($corpus);
	
	return true;
}


/** 
 * Delete all corpora belonging to the specified user. 
 * @param string $username    Username: person whose corpora are to be deleted.
 */
function delete_user_installed_corpora(string $username) : bool
{
	global $User;

	/* only admin or the owner can delete a user corpus */
	if (!$User->is_admin() || $User->username == $username)
		return false;
	/* check once to avoid multiple checks in loop below. */

	/* do not attempt to delete user corpora tghat are not visible */ 
	foreach(list_user_corpora($username, true) as $uc)
		delete_user_corpus(corpus_name_to_id($uc));

	return true;
}

/**
 * Install a user corpus.
 * 
 * @param  int    $user_id        ID of the new corpus's owner.
 * @param  array  $install_info   A hash of installation info. Must contain:
 *                                  - plugin_reg_id == what CorpusInstaller to use
 *                                  - input_files   == array of inputs. Can be [] if the plugin
 *                                    self-generates its data, e.g. if it is a probe of the web.
 *                                  - colour_scheme      == colour scheme entry for corpus_info
 *                                  - title         == descriptive title
 *                                  - r2l           == bool, is this corpus r2l script? 
 *                                  - language      == ISO code for the language.
 * @param  string $error_message  Message explaining what went wrong can go here as out-param.
 *                                (Optional.)
 * @return int                    Null in case of error, otherwise, the integer ID of the corpus
 *                                that has been successfully installed.
 */
function install_user_corpus(?int $user_id, array $install_info, string &$error_message = '') : ?int
{
	global $Config;
	global $User;

	/* before we start, tidy up the query cache for any old plugin-temp files */
	sweep_stray_cache_files(false);

	$install_begin_time = time();

	/* convenience variables from out of our hash of data. */
	$plugin_reg_id = (int)$install_info['plugin_reg_id'];
	$input_files = empty($install_info['input_files']) ? [] : $install_info['input_files'];


	if (!($pl = get_plugin_info($plugin_reg_id)))
	{
		$error_message = "Cannot install corpus with an Installer plugin that is not in the registry!";
		return null;
	}

	if (PLUGIN_TYPE_CORPUSINSTALLER != $pl->type)
	{
		$error_message = "Cannot install corpus with a Plugin that is not a CorpusInstaller!";
		return null;
	}


	if (is_null($user_id))
		$u_info = $User;
	else
		$u_info = get_user_info_by_id($user_id);

	if (!$u_info)
	{
		$error_message = 'Cannot install corpus for user who doesn\'t exist!';
		return null;
	}

	if (1 > $max_tokens = get_corpus_installer_privilege_tokens($plugin_reg_id, $u_info->username))
	{
		$error_message = 'Your account doesn\'t have permission to use this CorpusInstaller!';
		return null;
	}


	/*
	 * REMOVE TIME LIMIT: this could be a long 'un.
	 */
	php_execute_time_unlimit();
	/* note that caller should have used "disconnect_browser_and_continue()" */



	/* install function should call on the CorpusInstaller plugin to provide the variant bits. */

	$engine = new $pl->class($pl->extra);

	if (!$engine->status_ok())
	{
		$error_message = $engine->error_desc();
		goto install_user_corpus_cleanup_0;
	}

	/* now we have the engine, we can do the sanity check on whether input_files is empty. */ 
	if ($engine->needs_input_files() && empty($input_files))
	{
		$error_message = 'No input files were specified for the corpus!!';
		goto install_user_corpus_cleanup_0;
	}

	$engine->set_max_input_tokens($max_tokens);

	/* create dummy row in corpus info, to preserve our identifier in advance. */
	$tmp_name = escape_sql('-' . substr(uniqid(null,true), 0, 19));
	/* note that we use an illegal handle character ('-') and then randomness to assure uniqueness for the next few milliseconds! */

	$word_collate = get_best_sql_collation(false, false);
	/* cqpweb-add-on-suite fix: CQPweb wrote word_collage and a stray comma */
	do_sql_query("insert into corpus_info (corpus, owner, cwb_external, visible, word_collate) 
						values 
										('$tmp_name', '{$u_info->username}', 0, 0, '$word_collate')");

	$corpus_id = get_sql_insert_id();

	/* so we now might as well add the rest of the basic info ... */
	$name  = make_user_corpus_handle($corpus_id);
	$NAME  = strtoupper($name);
	$r2l   = $install_info['r2l'] ? '1' : '0';
	$title = escape_sql($install_info['title']);
	$colour_scheme = trim($_GET['colourScheme'] ?? 'blue');
	if (!in_array($colour_scheme, array_keys(list_css_colour_schemes())))
		$colour_scheme = 'blue';
	$colour_scheme = '~' . $colour_scheme;


	do_sql_query("update corpus_info 
						set
							corpus             = '$name',
							cqp_name           = '$NAME',
							main_script_is_r2l = $r2l,
							title              = '$title',
							colour_scheme      = '$colour_scheme',
							access_statement   = 'This corpus has been installed by an individual user; only that user can choose to share it.'
						where id = $corpus_id");

	$engine->set_corpus_name($name);
	$engine->set_corpus_id($corpus_id);
	
	if (!empty($install_info['plugin_q_get_data']))
	{
		$engine->supply_user_answers($install_info['plugin_q_get_data']);
		if (!$engine->status_ok())
		{
			$error_message = 'Corpus installer error: '. $engine->error_desc(false);
			goto install_user_corpus_cleanup_1;
		}
	}


	/* register this corpus install job */
	if (!($job_id = register_installer_process($corpus_id, $u_info->id, $plugin_reg_id)))
	{
		$error_message = 'Could not register the corpus-installer process.';
		goto install_user_corpus_cleanup_1;
	}



	/* web folder setup */
 	$link_path = get_user_corpus_web_path($corpus_id, $u_info->username);

	if (file_exists($link_path))
	{
		if (!is_link($link_path))
			recursive_delete_directory($link_path);
		else
			unlink($link_path);
	}

	if (! symlink("../../../exe", $link_path))
	{
		$error_message = 'Could not create web directory for the new corpus.';
		goto install_user_corpus_cleanup_2;
	}





	chmod($link_path, 0775);

	/* wait for our turn in the queue to come up */
	while (0 != ($duration = guess_installer_process_waittime($job_id)))
		sleep($duration);

	/*
	 * yawn ....
	 */


	/* run preparation (building/tagging) */
	update_installer_process_status($job_id, INSTALLER_STATUS_TAGGING);

	if ($engine->needs_input_files())
		$engine->add_input_file($input_files);

	if ( ! $engine->do_setup() )
	{
		$error_message = $engine->error_desc();
		goto install_user_corpus_cleanup_2;
	}


	/* check for the tagger having potentially given us empty files. */
	$seen_some_data = false;
	foreach ($engine->get_infile_info() as $path)
	{
		$src = fopen($path, "r");
		while (false !== ($line = fgets($src)))
			if ($line[0] != '<')
			{
				$seen_some_data = true;
				break;
			}
		fclose($src);
		/* no need to continue checking once we've found something. */
		if ($seen_some_data)
			break;
	}
	if (!$seen_some_data)
	{
		$error_message = 'Input files for corpus did not contain any non-XML lines.';
		goto install_user_corpus_cleanup_2;
	}



	/* do corpus encoding */
	update_installer_process_status($job_id, INSTALLER_STATUS_ENCODING);

	$datadir = standard_corpus_index_path($name);

	if (realpath($datadir) == realpath($Config->dir->index)) // bug blocker. Just in case.
	{
		$error_message = "cqpweb: critical bug: datadir is index dir!!!!";
		goto install_user_corpus_cleanup_2;
	}
	if (is_dir($datadir))
	{
		if (!is_link($datadir))
			recursive_delete_directory($datadir);
		else
			unlink($datadir);
	}
	mkdir($datadir, 0775);

	$regfile = standard_corpus_reg_path($name);

	$encode_comm_errs = [];
	$encode_command = cwb_encode_new_corpus_command(
									$name, $engine->get_charset(), $datadir, 
									$engine->get_infile_info(), $engine->get_p_attribute_info(), $engine->get_s_attribute_info(),
									true, /* no matter what kind of input data, we never want to include unknown XML as literal tokens */ 
									$encode_comm_errs);
	if (false === $encode_command)
	{
		$error_message = implode("/", $encode_comm_errs);
		goto install_user_corpus_cleanup_3;
	}

	$exit_status_from_cwb = 0;
	$output_lines_from_cwb = array($encode_command);

	exec($encode_command, $output_lines_from_cwb, $exit_status_from_cwb);
	if (0 != $exit_status_from_cwb)
	{
		$error_message = "Encoding error:" . array_pop($output_lines_from_cwb). array_pop($output_lines_from_cwb);
		goto install_user_corpus_cleanup_4;
	}

	/* registry will have been created by the previous step */
	chmod($regfile, 0664);



	/* do indexing and compression */
	update_installer_process_status($job_id, INSTALLER_STATUS_INDEXING);

	$qreg = escapeshellarg($Config->dir->registry);

	$output_lines_from_cwb[] = $makeall_command = "{$Config->path_to_cwb}cwb-makeall -r $qreg -V $NAME 2>&1";

	exec($makeall_command, $output_lines_from_cwb, $exit_status_from_cwb);
	if (0 != $exit_status_from_cwb)
	{
		$error_message = "Indexing error: " . array_pop($output_lines_from_cwb) . array_pop($output_lines_from_cwb);
		goto install_user_corpus_cleanup_4;
	}

	if ( ! cwb_compress_corpus_index($NAME, $output_lines_from_cwb))
	{
		$error_message = "Compression error: " . array_pop($output_lines_from_cwb). array_pop($output_lines_from_cwb);
		goto install_user_corpus_cleanup_4;
	}

	/* after this point, there is no reason to use the GOTO CLEANUP bits:
	 * the delete_corpus funcs will be capable of handling it. 
	 * A GOTO is used in case there is a failure of an SQL query. */


	/* do other misc setup */
	update_installer_process_status($job_id, INSTALLER_STATUS_SETUP);

	update_corpus_indexing_notes($corpus_id, $output_lines_from_cwb);

	/* now the CWB index has been created, we can do the following: */
	update_corpus_index_size($corpus_id);

	if ($engine->get_xml_datatype_check_needed())
		check_corpus_xml_datatypes($corpus_id);


	/* sql table inserts */

	foreach ($engine->get_sql_for_corpus() as $s)
		if (false === do_sql_query($s))
			goto install_user_corpus_cleanup_5;

	/* if user specified "und" for language, that means, "ask the plugin". */
	$install_lang = $install_info['language'] ?? 'und';
	if ('und' == $install_lang)
		$install_lang = $engine->get_corpus_language() ?? 'und';
	update_corpus_language($corpus_id, $install_lang);


	/* update the ceql bindings ... */

	$bind = $engine->get_annotation_bindings();

	update_corpus_ceql_bindings($corpus_id, $bind);

	if (isset($bind['tertiary_annotation_tablehandle']))
	{
		/* do we have it? */
		if (!get_tertiary_mapping_table($bind['tertiary_annotation_tablehandle']))
		{
			/* allow plugin to add it */
			$table = $engine->declare_maptable();
			if (!empty($table))
			{
				$mappings = serialise_mapping_table($table);
				add_tertiary_mapping_table($bind['tertiary_annotation_tablehandle'], "**Maptable from plugin {$pl->class}", $mappings);
			}
		}
	}


	/* text metadata setup */
	$engine->do_metadata();
	// in future we might allow users to add actual metadata after setup...
	// but we can allow the plugin to do whatever it wants!


	/* time to run freqlist setup */
	update_installer_process_status($job_id, INSTALLER_STATUS_FREQLIST);

	setup_all_corpus_freqlist_data($name);

	update_corpus_sttr($corpus_id);

	/* all done! */
	update_installer_process_status($job_id, INSTALLER_STATUS_DONE);

	$secs = time() - $install_begin_time;
	if ($secs < 60)
		$dur = "$secs seconds";
	else if ($secs < 3600)
		$dur = intdiv($secs, 60) . " minutes, " . ($secs % 60) . " seconds";
	else if ($secs < 86400)
		$dur = intdiv($secs, 3600) . " hours, " . intdiv( ($secs % 3600) , 60) . " minutes";
	else
		$dur = number_format( intdiv($secs , 86400), 0) . " days, " . round( ((float)($secs % 3600))/60.0 , 1). " hours";

	$msg = "Corpus [$name]{$title}[/] is ready to use. Install time: $dur.";

	if (null !== ($realsize = $engine->get_max_tokens_applied()))
	{
		$overflow_warning = "Warning: your input data was too long. It has been truncated to ". number_format($realsize,0) . " tokens.";
		$msg .= "\n" . $overflow_warning;
		append_to_corpus_indexing_notes($corpus_id, [$overflow_warning]);
	}

	set_installer_process_complete_message($job_id, $msg);

	/* corpora only become visible when they are complete (to stop them appearing in anyone's list) */
	update_corpus_visible($corpus_id, true);


	$engine->do_cleanup(false); /* don't delete the original files */

	add_variable_corpus_metadata($corpus_id, "Corpus installer that generated this corpus", $pl->description);

	add_variable_corpus_metadata($corpus_id, "Time taken to create this corpus", $dur);

	if (isset($overflow_warning))
		add_variable_corpus_metadata($corpus_id, "Truncation:", $overflow_warning);


	return $corpus_id;


	/*
	 * MAIN PART OF FUNCTION DONE
	 */

	/* cleanup if there was a problem and we had to abort. Cleanup steps are in reverse order. */


install_user_corpus_cleanup_5:

	foreach($engine->get_sql_for_abort() as $s)
		do_sql_query($s);
	/* this abort probably won't ever be utilised - only in case of SQL query fail 
	   when running the statements provided by the $engine. */ 


install_user_corpus_cleanup_4:

	unlink($regfile);


install_user_corpus_cleanup_3:

	recursive_delete_directory($datadir);


install_user_corpus_cleanup_2:

	/* remove the web directory */
	if (is_link($link_path))
		unlink($link_path);


install_user_corpus_cleanup_1:

	/* delete the stub entry that we created & reserved. */
	do_sql_query("delete from corpus_info where id = $corpus_id");



install_user_corpus_cleanup_0:

	$engine->do_cleanup();

	/* record what went wrong. Create a fake entry in the job table, if need be. */
	$error_message = empty($error_message) ? 'Unknown error (abort was triggered).' : $error_message;
	
	if ($job_id ?? false)
		set_installer_process_status_abort($job_id, $error_message);
	else
		fake_installer_process_for_error($corpus_id ?? null, $u_info->id, $plugin_reg_id, $error_message);

	return null;
}



/**
 * User-alert function for completion of corpus-install.
 * 
 * @param  string  $which        Either 'complete' or 'error' to determine what message gets sent.
 * @param  int     $user_id      User ID of addressee.
 * @param  mixed   $extra_info   If 'complete': the corpus integer ID. If 'error': the error message. 
 * @return bool                  Return value as from mail().
 */
function send_user_corpus_install_email(string $which, int $user_id, $extra_info = null) : bool 
{
	if (!($u = get_user_info_by_id($user_id)))
		return false;
	
	$mail_address = $u->email;
	
	if ('complete' == $which)
	{
		/* in this case, we expect "extra_info" to be the corpus ID. */
		if (!is_null($extra_info))
		{
			$c = get_corpus_info_by_id($extra_info); 
					$mail_subject =	"CQPweb says: your corpus is now installed and ready to use ({$c->title})";
			$main_para = "Your corpus is now installed and ready to use."; 
			$main_para .= "\n\nIt can be accessed at the following address:\n\n   " . url_absolutify(get_user_corpus_web_path($c->id, $u->username));
		}
		else
		{
			$mail_subject =	"CQPweb says: your corpus is now installed and ready to use";
			$main_para = "Your corpus is now installed and ready to use."; 
		}
	}
	else if ('error' == $which)
	{
		/* in this case, we expect "extra_info" to be the error message. */
		$mail_subject =	"CQPweb says: an error occurred while setting up your corpus"; 
		$main_para = "There was an error in the process of installing your corpus.";
		if (!empty($extra_info))
			$main_para .= "\n\nThe system error message was as follows: \n\n   $extra_info\n\n"
					. "If you receive error messages of this kind repeatedly, you\n\nshould contact the system administrator.";
	}

	$n = empty($u->realname) ? $u->username :  $u->realname; 
	
	$mail_body = <<<END_OF_EMAIL
		Dear $n,
		
		$main_para 
		
		best regards,
		
		The CQPweb server.
		
		END_OF_EMAIL;
	
	return send_cqpweb_email($mail_address, $mail_subject, $mail_body);
}











/*
 * ============================
 * INSTALLER PROCESS MANAGEMENT
 * ============================
 */





function get_installer_process_info(int $id) : ?object
{
	$r = do_sql_query("select * from user_installer_processes where id = $id");

	if (0 < mysqli_num_rows($r))
		return mysqli_fetch_object($r);
	else
		return null;
}


/**
The argument specifies the order. Null -> default order by ID (primary key). 
True = last modification time, oldest first.
False = last modification time, newest first.
*/
function get_all_installer_process_info(?bool $order_oldest_first = null) : array
{
	if (null === $order_oldest_first)
		$ob = '`id`';
	else
		$ob = '`last_status_change` ' . ($order_oldest_first ? 'asc' : 'desc');

	return get_all_sql_objects("select * from user_installer_processes order by $ob", 'id');
}

function list_installer_processes_of_user(string $username) : array
{
	$id = user_name_to_id($username);
	return list_sql_values("select id from user_installer_processes where `user_id` = $id order by `id`");
}

function list_installer_processes_with_status(int $status) : array
{
	return list_sql_values("select id from user_installer_processes where `status` = $status order by `id`");
}

function list_installer_processes_queued_ahead(int $my_id) : array
{
	return list_sql_values("select `id` from user_installer_processes where `id` < $my_id and `status` = ".INSTALLER_STATUS_WAITING);
}

/**
 * Estimates how many seconds a process should wait before checking again 
 * to see if it is at the top of the job queue yet.
 * 
 * If we ARE at the top of the job queue, returns 0 to indicate a process can start.
 * 
 * @param  int $job_id  ID of the job in the installer-process registry.
 * @return int          Number of seconds that the caller should wait.
 */
function guess_installer_process_waittime(int $job_id) : int
{
	global $Config;
	
	$counts = count_installer_processes_by_status();
	
	/* n of processes doing something */
	$n_proc 	= $counts[INSTALLER_STATUS_TAGGING]
				+ $counts[INSTALLER_STATUS_ENCODING]
				+ $counts[INSTALLER_STATUS_INDEXING]
				+ $counts[INSTALLER_STATUS_FREQLIST]
				+ $counts[INSTALLER_STATUS_SETUP]
				;
	
	/* give permission to run if there is a spare slot by returning 0. */
	if ($Config->max_installer_processes > $n_proc)
		return 0;
	
	/* OK, we need to wait. How long for? How long is the queue */
	$procs_in_queue = count(list_installer_processes_queued_ahead($job_id));
	
	/* if there was nothing ahead in the queue, we'd check after the default period. */
	if (0 == $procs_in_queue)
		return $Config->installer_process_wait_secs;
	
	/* OK, there are things ahead of us in the queue, AND the max processes are filled.
	 * So, we delay our checkback for an extra (default period) seconds per "batch" in the queue. */
	return $Config->installer_process_wait_secs + ($Config->installer_process_wait_secs * intdiv($procs_in_queue, $Config->max_installer_processes));
	
	/* EG: if the max is 5 and there are 15 in the queye, we wait 12 seconds to check. */
}


/**
 * List the counts of processes of different types in the installer-process log.
 * 
 * @return array   Array of integers; keys equal INSTALLER_STATUS constants.
 */
function count_installer_processes_by_status() : array
{
	/* pre-set the keys so they all get included, regardless of whether the DB has any */
	$count = [
			INSTALLER_STATUS_UNKNOWN  =>0,
			INSTALLER_STATUS_WAITING  =>0,
			INSTALLER_STATUS_TAGGING  =>0,
			INSTALLER_STATUS_ENCODING =>0,
			INSTALLER_STATUS_INDEXING =>0,
			INSTALLER_STATUS_FREQLIST =>0,
			INSTALLER_STATUS_SETUP    =>0,
			INSTALLER_STATUS_DONE     =>0,
			INSTALLER_STATUS_ABORTED  =>0,
	];
	
	$result = do_sql_query("select distinct(`status`) as s, count(*) as n from user_installer_processes group by `status`");
	
	while ($o = mysqli_fetch_object($result))
		$count[$o->s] = (int)$o->n; 
	
	return $count;	
}


/**
 * 
 * @para   string $username  Username.
 * @param  int    $status    If specified, the count is returned for processes with the given status. 
 *                           If not, the count is for all processes. 
 * @return int               How many processes were found.
 */
function count_installer_processes_of_user(string $username, ?int $status = null) : int
{
	static $cache = [];
	
	if (!isset($cache[$username]))
	{
		$id = user_name_to_id($username);
		$result = do_sql_query("select distinct(`status`) as s, count(*) as n from user_installer_processes where user_id = $id group by `status`");
	
		$cache[$username] = array();

		while ($o = mysqli_fetch_object($result))
			$cache[$username][$o->s] = $o->n;
	}
	
	if (is_null($status))
		return array_sum($cache[$username]);
	else if (isset($cache[$username][$status]))
		return $cache[$username][$status];
	else 
		return 0;
}



function update_installer_process_status(int $id, int $new_status) : void
{
	do_sql_query("update user_installer_processes set `status` = $new_status where `id` = $id ");
}


function set_installer_process_status_abort(int $id, string $error_message) : void
{
	$s = INSTALLER_STATUS_ABORTED;
	$error_message = escape_sql($error_message);
	do_sql_query("update user_installer_processes set `status` = $s, error_message='$error_message' where `id` = $id ");
}


function abort_zombie_installer_process(int $job_id) : void
{
	global $User;
	if ($User->is_admin())
		set_installer_process_status_abort($job_id, "Process manually aborted by administrator as zombie.");
}



/**
 * Sets the corpus completion messaghe. Only works if status is "done".
 * @param int $id
 * @param string $message
 */
function set_installer_process_complete_message(int $id, string $message) : void
{
	$message = escape_sql($message);
	do_sql_query("update user_installer_processes set error_message='$message' where `id` = $id and `status` = " . INSTALLER_STATUS_DONE);	
}


/**
 * Adds a new installer process with initial WAITING status; returns its ID.
 * 
 * @param  int  $corpus_id       ID of the corpus (entry in corpus_info should have been pre-created).
 * @param  int  $user_id         ID of the user who owns this installer process.
 * @param  int  $plugin_reg_id   Plugin registry ID of the CorpusInstaller-type plugin. 
 * @return int                   ID in the installer process table of this process. Or, null for failure. 
 */
function register_installer_process(int $corpus_id, int $user_id, int $plugin_reg_id) : ?int
{
	/* clean up FIRST, as this might make life easier by freeing up a spot */
	delete_old_ok_installer_processes();
	
	$php_pid       = getmypid();
	$s             = INSTALLER_STATUS_WAITING;
	
	$sql = "insert into user_installer_processes 
					( corpus_id, user_id, php_pid, plugin_reg_id,`status`) 
					values 
					($corpus_id,$user_id,$php_pid,$plugin_reg_id,$s)";
	
	do_sql_query($sql);
	
	if (0 != ($installer_id = get_sql_insert_id()))
		return $installer_id;
	else 
		return null;
}


function delete_installer_process(int $id) : void
{
	do_sql_query("delete from user_installer_processes where `id` = $id ");
}


/** Deletes all DONE-status installer processes that are older than a given number of weeks (4 by default). */
function delete_old_ok_installer_processes(int $weeks = 4) : void
{
	$n_hours = 24 * 7 * $weeks;
	$now = date('Y-m-d H:i:s'); /* this is the string format to feed into TIMESTAMPDIFF() */ 
	$done = INSTALLER_STATUS_DONE;
	do_sql_query("delete from user_installer_processes where `status`= $done and $n_hours <= TIMESTAMPDIFF(HOUR, `last_status_change`, '$now')");
}


/**
 * Creates a fake entry in the installer process table to store some error message
 * that is emitted *before* the job entry is created (otherwise, such a message is
 * basically dropped on the floor)
 */
/**
 * 
 * @param  int    $corpus_id      The ID of the corpus whose installation was affected; this *can* be null.
 * @param  int    $user_id        ID of the user who owns this installer process.
 * @param  int    $plugin_reg_id  Plugin registry ID of the CorpusInstaller-type plugin. 
 * @param  string $error_message  Mwssage to record in the fake installer process table entry.
 * @return int                    ID in the installer process table of this process. Or, null for failure. 
 */
function fake_installer_process_for_error(?int $corpus_id, int $user_id, int $plugin_reg_id, string $error_message) : ?int
{
	$php_pid       = getmypid();
	$s             = INSTALLER_STATUS_ABORTED;
	$error_message = escape_sql($error_message);
	
	if (null === $corpus_id)
		$corpus_id = 'NULL';
	
	$sql = "insert into user_installer_processes 
					( corpus_id, user_id, php_pid, plugin_reg_id,`status`,error_message) 
					values 
					($corpus_id,$user_id,$php_pid,$plugin_reg_id,$s,    '$error_message')";
	
	do_sql_query($sql);
	
	if (0 != ($installer_id = get_sql_insert_id()))
		return $installer_id;
	else 
		return null;	
	
}


/*
 * ================================
 * GRANT functions for user corpora
 * ================================
 */



function grant_user_corpus_access(int $corpus_id, int $grantee_id, string $comment = '') : void
{
	global $User; 
	
	if (!$User->is_admin_or_owner_by_id($corpus_id))
		return;
	
	if (0 == get_sql_value("select count(*) from user_colleague_grants where corpus_id = $corpus_id and grantee_id = $grantee_id"))
	{
		$comment = escape_sql($comment);
		do_sql_query("insert into user_colleague_grants (corpus_id, grantee_id, comment) VALUES ($corpus_id,$grantee_id,'$comment')");
	}
}


function ungrant_user_corpus_access(int $corpus_id, int $grantee_id) : void
{
	global $User;
	
	if ($grantee_id != $User->id && !$User->is_admin_or_owner_by_id($corpus_id))
		return;
	
	do_sql_query("delete from user_colleague_grants where corpus_id=$corpus_id and grantee_id=$grantee_id");
}


function revoke_all_access_to_user_corpus(int $corpus_id) : void
{
	global $User;
	
	if (!$User->is_admin_or_owner_by_id($corpus_id))
		return;
	
	do_sql_query("delete from user_colleague_grants where corpus_id=$corpus_id ");
}


/**
 * Returns an array of corpus_info entries, with each one having additional "grant_comment" and grantee_id members.
 */
function get_all_user_corpus_grants_outgoing(int $user_id) : array
{
	$username = user_id_to_name($user_id);
	return get_all_sql_objects("select comment as grant_comment, grantee_id, corpus_info.* 
										from user_colleague_grants 
										join corpus_info on user_colleague_grants.corpus_id = corpus_info.id 
										where corpus_info.owner = '$username'");
}


/**
 * Returns an array of corpus_info entries, with each one having an additional "grant_comment" member.
 */
function get_all_user_corpus_grants_incoming(int $user_id) : array
{
	/* note the objects returned are corpus_info objects, plus an extra member so we can reference "corpus_id" */
	return get_all_sql_objects("select comment as grant_comment, corpus_info.* 
										from user_colleague_grants 
										join corpus_info on user_colleague_grants.corpus_id = corpus_info.id 
										where grantee_id = $user_id");
}


function user_corpus_is_granted_to_user(int $corpus_id, int $user_id) : bool
{
	return 0 < get_sql_value("select count(*) from user_colleague_grants where corpus_id=$corpus_id and grantee_id=$user_id");
}



function subcorpus_is_granted_to_user(int $subcorpus_id, int $user_id) : bool
{
	// TODO sharing of subscorpora is not yet implemented 
	return false;
}

