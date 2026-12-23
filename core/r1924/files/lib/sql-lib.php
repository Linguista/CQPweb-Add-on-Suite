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
 * This file contains CQPweb's database layer. These functions wrap around
 * the various mysqli functions to ease the process of working with MySQL/MariaDB.
 *
 * NOTE: As of PHP 8, mysqli throws exceptions all over the place (esp. if strict mode is on).
 * This messed up all the CQPweb error reporting which is based on checking the return value
 * and calling an exiterror function if something is wrong. So in this file, calls to any
 * but the absolutely most trivial mysqli functions are in try/catch blocks,
 * in an attempt to keep the exception insanity confined to this interface layer and not
 * have it strewn throughout the system like some nutter spilled goto spaghetti all over it.
 */


/**
 * Class that wraps an SQL daemon prepared statement (i.e. one that allows binding of values to parameters,
 * and avoids recompilation of the SQL syntax each time it is run, for select/insert inside loops for example)
 * ... much as do_sql_query() and friends wrap procedural calls to to mysqli_* functions.
 * 
 * Some docs on how this all works, see,
 * 
 *     https://dev.mysql.com/doc/apis-php/en/apis-php-mysqli.html
 *     https://dev.mysql.com/doc/refman/8.0/en/sql-prepared-statements.html
 *     https://www.php.net/manual/en/mysqli-stmt.result-metadata.php
 */
class SqlStatement
{
	/** maximum bindable parameters that an SQL command passed to this object can contain. */
	const MAX_PARAMS  = 12;
	
	/** maximum bindable output fields that can be SELECTed by an SQL command passed to this object */ 
	const MAX_RESULTS = 12;
	
	
	/** container for the mysqli_statement object that we're wrapping.  */
	private $inner_stmt;
	
	/** boolean: whether or not there are result values waiting to be fetched. */
	private $has_results;
	
	/** array of the names of the variables that are going to be bound to the SQL result values. */
	private $result_names;
	
	/** record of the original SQL statement - including ? for the bound parameters. */ 
	private $sql_record;
	
	/**
	 * Create a prepared statement.
	 * 
	 * @param string $sql          The SQL statement with ? as variable binders.
	 * @param array  $param_spec   A map of names to types (where a type is a 1-char string, 
	 *                             with i or d or s for integer, double, string respectively; 
	 *                             strings can be used for integers bigger than PHP can represent as ints).
	 */
	public function __construct(string $sql, array $param_spec)
	{
		if (count($param_spec) > self::MAX_PARAMS)
			exiterror("Too many parameter specifiers for new SqlStatement!");
		
		$this->sql_record = $sql = append_sql_comment($sql);
		
		$this->inner_stmt = get_global_sql_link()->prepare($sql);
		
		$types_to_bind = '';
		$ix = 0;
		
		foreach($param_spec as $param_name =>$type)
		{
			if (!preg_match('/[ids]/', $type))
				exiterror("Invalid SqlStatement parameter type specifier '$type'");
			
			/* member names in "finder" are used to get things in the right order in the bind_param call below. */ 
			$finder[$ix++] = $member = "_param_$param_name"; 
			$this->$member = null;
			$types_to_bind .= $type;
		}
		
		while ($ix < self::MAX_PARAMS)
		{
			$finder[$ix++] = $member = "_param_NULL_$ix"; 
			$this->$member = null;
		}
		
		switch(count($param_spec))
		{
		case  0: break;
		case  1: 
			$this->inner_stmt->bind_param($types_to_bind, 
			                              $this->{$finder[0]}); 
			break;
		case  2: 
			$this->inner_stmt->bind_param($types_to_bind, 
			                              $this->{$finder[0]}, $this->{$finder[1]}); 
			break;
		case  3: 
			$this->inner_stmt->bind_param($types_to_bind, 
			                              $this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]}); 
			break;
		case  4: 
			$this->inner_stmt->bind_param($types_to_bind, 
			                              $this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]}); 
			break;
		case  5: 
			$this->inner_stmt->bind_param($types_to_bind, 
			                              $this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]}, 
			                              $this->{$finder[4]}); 
			break;
		case  6: 
			$this->inner_stmt->bind_param($types_to_bind, 
			                              $this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]}, 
			                              $this->{$finder[4]}, $this->{$finder[5]}); 
			break;
		case  7: 
			$this->inner_stmt->bind_param($types_to_bind, 
			                              $this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]}, 
			                              $this->{$finder[4]}, $this->{$finder[5]}, $this->{$finder[6]}); 
			break;
		case  8: 
			$this->inner_stmt->bind_param($types_to_bind, 
			                              $this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]}, 
			                              $this->{$finder[4]}, $this->{$finder[5]}, $this->{$finder[6]},  $this->{$finder[7]}); 
			break;
		case  9: 
			$this->inner_stmt->bind_param($types_to_bind, 
			                              $this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]}, 
			                              $this->{$finder[4]}, $this->{$finder[5]}, $this->{$finder[6]},  $this->{$finder[7]}, 
			                              $this->{$finder[8]});
			break;
		case 10: 
			$this->inner_stmt->bind_param($types_to_bind, 
			                              $this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]}, 
			                              $this->{$finder[4]}, $this->{$finder[5]}, $this->{$finder[6]},  $this->{$finder[7]}, 
			                              $this->{$finder[8]}, $this->{$finder[9]});
			break;
		case 11: 
			$this->inner_stmt->bind_param($types_to_bind, 
			                              $this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]}, 
			                              $this->{$finder[4]}, $this->{$finder[5]}, $this->{$finder[6]},  $this->{$finder[7]}, 
			                              $this->{$finder[8]}, $this->{$finder[9]}, $this->{$finder[10]});
			break;
		case 12: 
			$this->inner_stmt->bind_param($types_to_bind, 
			                              $this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]}, 
			                              $this->{$finder[4]}, $this->{$finder[5]}, $this->{$finder[6]},  $this->{$finder[7]}, 
			                              $this->{$finder[8]}, $this->{$finder[9]}, $this->{$finder[10]}, $this->{$finder[11]});
			break;
		default:
			/* ought never to be reached */
			exiterror("Database layer error: Cannot use the SqlStatement with more than 12 parameters!");
		}
	}
	
	public function __destruct()
	{
		$this->inner_stmt->close();
	}
	
	/**
	 * Run the prepared statement for a set of parameters. 
	 * 
	 * @param array $arg_map   Map of param names to values. 
	 */
	public function execute(array $arg_map, bool $errs_are_fatal = true) : void
	{
		foreach ($arg_map as $param_name => $arg)
		{
			$member = "_param_$param_name"; 
			$this->$member = $arg;
		}
		if (!$this->inner_stmt->execute())
		{
			if ($errs_are_fatal)
				exiterror_sqlquery($this->inner_stmt->errno, $this->inner_stmt->error, $this->sql_record);
			else
				return;
		}
		$this->output_setup();
	}
	
	/**
	 * Return true if there will be fetchable results. 
	 * (Not sure if this function is needed....)
	 * @return bool
	 */
	public function fetchable() : bool
	{
		return $this->has_results;
	}
	
	/**
	 * Fetch a result object from the most recent execution of
	 * the prepared query. null means no results left.
	 *
	 * @return object
	 */
	public function fetch() : ?object
	{
		if ( !$this->has_results || !($this->inner_stmt->fetch()) )
			return null; /* no results left; or, no output anyway. */
		
		$o = new stdClass;
		
		foreach ($this->result_names as $name)
		{
			$member = "_result_$name";
			$o->$name = $this->$member;
		}
		
		return $o;
	}
	
	/** Function to set up the result bindings after the query executes for the first time. */
	private function output_setup() : void
	{
		static $has_run = false;
		if ($has_run)
			return;
		
		$result = $this->inner_stmt->result_metadata();
		
		if (false !== $result)
		{
			$ix = 0;
			while ($f = $result->fetch_field())
			{
				$this->result_names[] = $f->name;
				$finder[$ix++] = $member =  "_result_$f->name";
				$this->$member = null;
			}
			$this->has_results = 0 < count($finder);
			$result->close();
		}
		else
			$this->has_results = false;
			/* no results to bind. So don't bind anything. */
		
		if ($this->has_results)
		{
			switch(count($finder))
			{
			case 1:
				$this->inner_stmt->bind_result($this->{$finder[0]});
				break;
			case 2:
				$this->inner_stmt->bind_result($this->{$finder[0]}, $this->{$finder[1]});
				break;
			case 3:
				$this->inner_stmt->bind_result($this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]});
				break;
			case 4:
				$this->inner_stmt->bind_result($this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]});
				break;
			case 5:
				$this->inner_stmt->bind_result($this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]},
				                               $this->{$finder[4]});
				break;
			case 6:
				$this->inner_stmt->bind_result($this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]},
				                               $this->{$finder[4]}, $this->{$finder[5]});
				break;
			case 7:
				$this->inner_stmt->bind_result($this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]},
				                               $this->{$finder[4]}, $this->{$finder[5]}, $this->{$finder[6]});
				break;
			case 8:
				$this->inner_stmt->bind_result($this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]},
				                               $this->{$finder[4]}, $this->{$finder[5]}, $this->{$finder[6]},  $this->{$finder[7]});
				break;
			case 9:
				$this->inner_stmt->bind_result($this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]},
				                               $this->{$finder[4]}, $this->{$finder[5]}, $this->{$finder[6]},  $this->{$finder[7]},
				                               $this->{$finder[8]});
				break;
			case 10:
				$this->inner_stmt->bind_result($this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]},
				                               $this->{$finder[4]}, $this->{$finder[5]}, $this->{$finder[6]},  $this->{$finder[7]},
				                               $this->{$finder[8]}, $this->{$finder[9]});
				break;
			case 11:
				$this->inner_stmt->bind_result($this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]},
				                               $this->{$finder[4]}, $this->{$finder[5]}, $this->{$finder[6]},  $this->{$finder[7]},
				                               $this->{$finder[8]}, $this->{$finder[9]}, $this->{$finder[10]});
				break;
			case 12:
				$this->inner_stmt->bind_result($this->{$finder[0]}, $this->{$finder[1]}, $this->{$finder[2]},  $this->{$finder[3]},
				                               $this->{$finder[4]}, $this->{$finder[5]}, $this->{$finder[6]},  $this->{$finder[7]},
				                               $this->{$finder[8]}, $this->{$finder[9]}, $this->{$finder[10]}, $this->{$finder[11]});
				break;
			default: 
				exiterror("Database layer error: Cannot use the SqlStatement with more than 12 result fields!");
			}
		}
		
		$has_run = true;
	}
}


/** Can be used without escaping! Fetches array of objects; if no results returns empty array.*/
function do_sql_prepquery(string $sql, string $types, array $values) : array
{
	$param_spec = [];
	$arg_map    = [];
	
	for ($i = 0, $n = strlen($types) ; $i < $n ; $i++)
	{
		$param_spec["par$i"] = $types[$i];
		$arg_map["par$i"]    = $values[$i];
	}
	
	$st = new SqlStatement($sql, $param_spec);
	
	$st->execute($arg_map);
	
	$rows = [];
	if ($st->fetchable())
		while ($o = $st->fetch())
			$rows[] = $o;
	
	unset($st);
	
	return $rows;
}


/**
 * Wrapper for mysqli_real_escape_string().
 */
function escape_sql(string $str) : string
{
	return get_global_sql_link()->escape_string($str);
}


/**
 * Locates the general-use mysqli object and returns an object handle. 
 * 
 * @return mysqli   Object containig the link to the SQL database. 
 */
function get_global_sql_link() : mysqli
{
	global $Config;
	return $Config->get_slave_link('sql');
}


/**
 * Create a mysqli link object for the relational database, using the settings in the config object.
 * 
 * The $Config object calls this to set up its global, reusable link which is kept till CQPweb shuts down.
 * 
 * @return mysqli    An SQL connection as mysqli object.
 */
function create_sql_link() : mysqli
{
	global $Config;

	/* CQPweb was written against the assumption that SQL errors don't create an exception,
	   so do_sql_query() (and similar) look for a false-return from MySQLi and extract the error message
	   explicitly. In PHP 8.1, this assumption was invalidated, because the default MySQLi report-mode
       was changed to throwing an exception. 

	   It may prove easier to use the exception later on, but for now, we restore the old default behaviour. */
	mysqli_report(MYSQLI_REPORT_OFF);

	$link = mysqli_init();

	/* setup some options ... first, enable LOAD LOCAL INFILE.
	 * (If L-D-L is deactivated at the mysqld end, e.g. by my.cnf,
	 * this won't help, but won't hurt either.)   */
	try
	{
		/* apparently this call *can* throw an exception, though I don't see why */
		$e_m = 'Calling mysqli_options failed (**somehow**)!';
		if (!mysqli_options($link, MYSQLI_OPT_LOCAL_INFILE, true))
			throw new Exception($e_m);

		/* Let's have our floats and integers made into the right type of value. */
		if (null !== constant('MYSQLI_OPT_INT_AND_FLOAT_NATIVE'))
		{
			if (!mysqli_options($link, MYSQLI_OPT_INT_AND_FLOAT_NATIVE, true))
				throw new Exception($e_m);
		}
		/* above is only possible if we are using mysqlnd rather than libmysql for the connection;
		 * the tested const only exists if we have mysqlnd. Usefully, mysqli is always mysqlnd as of PHP 7. */
	}
	catch (Exception $e)
	{
		exiterror($e->getMessage());
	}

	/* force flag for persistent connection */
	$host = ('p' == $Config->sql_host[0] && ':' == $Config->sql_host[1]) ? $Config->sql_host : "p:{$Config->sql_host}";
	/* unlikely to improve performance very much... but it can't hurt. */

	/* now we can connect! */
	try
	{
		if (!mysqli_real_connect($link, $host, $Config->sql_user, $Config->sql_password, $Config->sql_schema))
			throw new Exception();
	}
	catch (Exception $e)
	{
		exiterror('CQPweb could not connect to the database engine - please try again later!');
	}

	/* utf-8 setting is dependent on a variable defined in config.inc.php */
	if ($Config->sql_utf8_set_required)
		if (!mysqli_set_charset($link, "utf8mb4"))
			exiterror('Could not set character set for database connection - critical error!');
	
	/* the newer default for "sql_mode" in v 5.7 + of MySQL and 10.2+ of MariaDB may create problems for CQPweb. */
	try
	{
		if (!mysqli_query($link, "set sql_mode = \"\""))
			throw new Exception();
	}
	catch (Exception $e)
	{
		exiterror('Could not set SQL mode - critical error!');
	}
	/* 
	 * TODO: in future, strict-SQL in the form of STRICT_TRANS_TABLES will continue to be default. 
	 * We want to comply with this, longterm. So, we need to fix any issues. 
	 * HOW: by running with STRICT switched on until all the problems are filtered out.
	 */
	
	return $link;
}


function get_cqpweb_db_version() : string
{
	return get_sql_value('select `value` from `system_info` where `setting_name` = "db_version"');
}


/* 
 * ===================
 * SQL query functions 
 * ===================
 */

/**
 * Should never be called except by do_sql_query or equivalent function.
 *
 * It inserts some additional info about what the query is, where it originated,
 * and which user is responsible, and embeds it into the query as a comment.
 *
 * @param  string  $sql   An SQL query string.
 * @return string         SQL query with an added comment for system monitoring.
 */
function append_sql_comment(string $sql) : string
{
	global $User;
	
	$u = (isset($User->username) ? $User->username : '???');
	$d = date(CQPWEB_UI_DATE_FORMAT);
	
	$bt = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
	
	/* this loop skips over the backtrace of the functions that are part of the SQL-lib such as do_sql_query();
	 * so far, the ones that are skipworthy all begin in do/delete/get/get_all/list/set. */
	for (
			$i = 1, $n = count($bt) 
			; 
			$i < $n && ( preg_match('/^(do|delete|get(_all)?|list|set)_(my)?sql_\w+$/', $bt[$i]['function'] ?? '') || 'SqlStatement' == ($bt[$i]['class'] ?? '') )
			; 
			$i++
		)
		/* SKIP FIRST LEVELS OF THE BACKTRACE INSIDE THE SQL FUNCTION LIB */
		;
	
	/* if we've gone through the whole thing, then reverse by one, and force use of file/line ....	 */
	if ($i == $n)
		unset($bt[--$i]['function']);
	
	/* include the function we've reached, if defined; if not, the file, if known; else go back one. */
	if (isset($bt[$i]['function']))
		$fdesc = "Function: {$bt[$i]['function']}()" ;
	else
		$fdesc = "In file: {$bt[$i]['file']} @ line {$bt[$i]['line']}" ;
	
	// version from 3.2 of the above -- might be better ????
// 	if ($i == $n)
// 		$i--; /* we ran out of backtrace; go back one, even if it's an sql-lib function. */
	
// 	/* we've hit the caller function. Print it, if defined; if not, we want the file location one frame down. */
// 	if (isset($bt[$i]['function']))
// 		$fdesc = "Function: {$bt[$i]['function']}()" ;
// 	else if (isset($bt[$i-1]['file']))
// 		$fdesc = "In file: {$bt[$i-1]['file']} @ line {$bt[$i-1]['line']}" ;
// 	else if (isset($_SERVER['SCRIPT_NAME']))
// 		$fdesc = "Within script: ". basename($_SERVER['SCRIPT_NAME']);
// 	else
// 		$fdesc = "(from unknown point in the CQPweb code)";
	
	return "$sql \n\t/* from User: $u | $fdesc | $d */";
}


/**
 * Does an SQL query on the CQPweb database, with error checking.
 * 
 * Auto-connects to the database if necessary.
 * 
 * Note - this function should replace all direct calls to mysqli_query,
 * thus avoiding duplication of error-checking code.
 * 
 * Returns the result resource.
 * 
 * @param  string              $sql             The SQL to run.
 * @param  bool                $store           If true, as by default, results are in RAM rather drawing on the server.
 *                                              Setting to true sends the MYSQLI_USE_RESULT flag, and no further queries 
 *                                              to the SQL daemon will be permitted till the mysqli_result is free()d.
 * @param  bool                $errs_are_fatal  If true, CQPweb will abort on query error (this is the norm and the default). 
                                                If false, the caller is allowed to deal with the error, indicated by false!
 * @return mysqli_result|bool                   If the query yields a result, then the mysqli_result object is returned.
 *                                              Otherwise, boolean true. It's not usually false, because if it would be false, the function aborts.
 *                                              However, if the param (errors are fatal) is set to false, then you CAN get a false return.
 */
function do_sql_query(string $sql, bool $store = true, bool $errs_are_fatal = true)
{
	$link = get_global_sql_link();
	
	$sql = append_sql_comment($sql);
	
	emit_sql_query($sql);
	
	$start_time = microtime(true);
	
	try
	{
		if (!($result = mysqli_query($link, $sql, $store ? MYSQLI_STORE_RESULT : MYSQLI_USE_RESULT)))
			throw new Exception();
	}
	catch (Exception $e)
	{
		if ($errs_are_fatal)
			exiterror_sqlquery(mysqli_errno($link), mysqli_error($link), $sql);
		else
			return false;
	}
	
	emit_sql_success(microtime(true) - $start_time);
	
	return $result;
}


/**
 * Do a set of SQL queries wrapped as a transaction, with rollback in case of error.
 * 
 * Like begin/queries/commit as separate actions, but if you don't need to do anything between,
 * this is convenient.
 * 
 * @param  array              $sql              As for do_sql_query().
 * @param  bool               $readonly         If true, the transaction is run read-only.
 *                                              Allegedly it can make SELECTs faster
 *                                              when InnoDB doesn't need to allow for UPDATEs.
 * @param  bool               $store            As for do_sql_query().
 * @param  bool               $errs_are_fatal   As for do_sql_query().
 * @return mysqli_result|bool                   Result of the final query; false in case of error. 
 */
function do_sql_transaction(array $sql, bool $readonly = false, bool $store = true, bool $errs_are_fatal = true) /*TODO php 8 : mysqli_result|bool */
{
	if (empty($sql))
		return true;
	
	$link = get_global_sql_link();
	
	emit_sql_note("Beginning SQL transaction (".count($sql). "statements: \n\t" . ($sql[0]??'') . "\n\tetc.\n");
	
	$start_time = microtime(true);
	
	try
	{
		if (!mysqli_begin_transaction($link, $readonly ? MYSQLI_TRANS_START_READ_ONLY : MYSQLI_TRANS_START_READ_WRITE))
			throw new Exception();
	}
	catch (Exception $e)
	{
		return $errs_are_fatal ? exiterror_sqlquery(mysqli_errno($link), mysqli_error($link), "(standard start transaction)") : false;
	}


	foreach($sql as $s)
	{
		$s = append_sql_comment($s);

		try
		{
			if (!($result = mysqli_query($link, $s, $store ? MYSQLI_STORE_RESULT : MYSQLI_USE_RESULT )))
			{
				emit_sql_note("Attempting rollback after receiving error #"
					. mysqli_errno($link)
					. ' (' .  mysqli_error($link) . ')...'
					);
				/* try/catch not needed, because if this call doesn't throw, we do, on the next line */
				if (mysqli_rollback($link))
					emit_sql_note("SQL transaction terminated - rolled back.");
				throw new Exception();
			}
		}
		catch (Exception $e)
		{
			/* if mysqli_rollback threw as well as mysqli_query(), we'll get error codes from rollback here;
			   thus why we emitted the codes from the call to query above, via emit_sql_note. */
			return $errs_are_fatal ? exiterror_sqlquery(mysqli_errno($link), mysqli_error($link), $s) : false;
		}
	}

	try
	{
		if (!mysqli_commit($link))
			throw new Exception();
	}
	catch (Exception $e)
	{
		return $errs_are_fatal ? exiterror_sqlquery(mysqli_errno($link), mysqli_error($link), "(standard commit transaction method)") : false;
	}

	emit_sql_note("SQL transaction completed and committed successfully in " . number_format(microtime(true) - $start_time, 3) . " seconds.");
	return $result ?? true;
}


/**
 * Does an SQL query and puts the result into an output file.
 * 
 * This works regardless of whether the server program (mysqld)
 * is allowed to write files or not.
 * 
 * The sql $query should be of the form "select [something] FROM [table] [other conditions]" 
 * -- that is, it MUST NOT contain "into outfile $filename", and the FROM must be in capitals. 
 * 
 * The output file is specified by $filename - this must be a full ABSOLUTE path.
 * (Use realpath() to make sure of this!)
 * 
 * This function can be used to create a dump file (new format post CWB 2.2.101)
 * for input to CQP e.g. in the creation of a postprocessed query. 
 * 
 * Its return value is the number of rows written to file. In case of problem,
 * exiterror_* is called here.
 */
function do_sql_outfile_query(string $sql, string $filename) : int
{
	global $Config;
	
	$link = get_global_sql_link();
	
	$sql = append_sql_comment($sql);
	
	if ($Config->sql_has_file_access)
	{
		/* We should use INTO OUTFILE */
		
		$into_outfile = 'INTO OUTFILE "' . escape_sql($filename) . '" FROM ';
		$replaced = 0;
		$sql = str_replace("FROM ", $into_outfile, $sql, $replaced);
		
		if (1 != $replaced)
			exiterror("This outfile query either does not contain FROM, or contains multiple instances of FROM:\n\t$sql");
		
		emit_sql_query($sql);

		try
		{
			if (!($result = mysqli_query($link, $sql)))
				throw new Exception();
		}
		catch (Exception $e)
		{
			exiterror_sqlquery(mysqli_errno($link), mysqli_error($link), $sql);
		}

		emit_sql_success();

		return mysqli_affected_rows($link);
		
	}
	else
	{
		/* we cannot use INTO OUTFILE, so run the query, and write to file ourselves */
		
		emit_sql_query($sql);
		
		try
		{
			/* avoid memory overhead for large result sets */
			if (!($result = mysqli_query($link, $sql, MYSQLI_USE_RESULT)))
				throw new Exception();
		}
		catch (Exception $e)
		{
			exiterror_sqlquery(mysqli_errno($link), mysqli_error($link), $sql);
		}
		
		emit_sql_success();
		
		if (!($fh = fopen($filename, 'w'))) 
			exiterror("SQL outfile query: Could not open file for write ( $filename )");
		
		$rowcount = 0;
		while ($row = mysqli_fetch_row($result)) 
		{
			fputs($fh, implode("\t", $row) . "\n");
			$rowcount++;
		}
		fclose($fh);
		
		return $rowcount;
	}
}


/**
 * Loads a specified text file into the given SQL table.
 * 
 * This is done EITHER with "LOAD DATA (LOCAL) INFILE", 
 * OR with a loop across the lines of the file.
 * 
 * The latter is EXTREMELY inefficient, but necessary if we're 
 * working on a box where LOAD DATA (LOCAL) INFILE has been disabled.
 * 
 * 
 * @param  string $table       Table to load to.
 * @param  string $filepath    Path to file to load from.
 * @param  bool   $no_escapes  If $no_escapes, "FIELDS ESCAPED BY" behaviour is 
 *                             set to an empty string (otherwise it is not specified).
 *                             This defaults to true. 
 * @return bool                The boolean returned by the (last) update/import query,
 *                             if all went well; false in case of error. 
 */
function do_sql_infile_query(string $table, string $filepath, bool $no_escapes = true) : bool
{
	global $Config;
	
	if (!is_file($filepath))
		return false;
	
	$table = escape_sql($table);
	
	/* massive if/else: overall two branches. */
	
	if (!$Config->sql_infile_disabled)
	{
		/* the normal sensible way */
		
		/* "infile" requires an absolute path when non-LOCAL, so let's always give it one. */
		$filepath = escape_sql(realpath($filepath)); 
		$sql = "{$Config->sql_LOAD_DATA_INFILE_command} '$filepath' INTO TABLE `$table`" . ($no_escapes ? ' FIELDS ESCAPED BY \'\'' : '');
		return do_sql_query($sql);
	}
	else
	{
		/* the nasty hacky workaround way */
		
		/* first we need to find out about the table ... */
		$fields = array();
		
		/* note: we currently allow for char, varchar, and (medium,big)text as "quote-needed"
		 * types, 
		 * because those are the ones CQPweb uses. There are, of course,
		 * others. See the MySQL manual. */
		
		$result = do_sql_query("describe $table");
		
		while ($f = mysqli_fetch_object($result))
		{
			/* format of "describe" is such that "Field" contains the fieldname,
			 * and "Type" its type. All types should be lowercase, but let's make sure */
			$f->Type = strtolower($f->Type);
			$quoteme = (bool)preg_match('/^((tiny|medium|long)?text\b|(var)?char\b)/', $f->Type);
			$fields[] = array('field' => $f->Field, 'quoteme' => $quoteme);	
		}
		
		$source = fopen($filepath, 'r');
		
		/* loop across lines in input file */
		while (false !== ($line = fgets($source)))
		{
			$data = explode("\t", rtrim($line, "\r\n"));
			
			$blob1 = $blob2 = '';
			
			for ( $i = 0 ; true ; $i++ )
			{
				/* require both a field and data; otherwise break */
				if (!isset($data[$i], $fields[$i]))
					break;
				$blob1 .= ", `{$fields[$i]['field']}`";
				
				if ( (!$no_escapes) && $data[$i] == '\\N' )
					/* data for this field is NULL, so type doesn't matter */
					$blob2 .= ', NULL';
				else if ( $fields[$i]['quoteme'] )
					/* data for this field needs quoting (string);
					 * necessary for security, but might possibly lead to data being
					 * escaped where we don't want it; if so, tant pis */
					$blob2 .= ',\'' . escape_sql($data[$i]) . '\'';
				else
					/* data for this field is an integer or like type */
					$blob2 .= ',' . (int)$data[$i];
			}
			
			$blob1 = ltrim($blob1, ', ');
			$blob2 = ltrim($blob2, ', ');
			$result = do_sql_query("insert into `$table` ($blob1) values ($blob2)");
		}
		
		
		fclose($source);
		
		return $result;
	}
	/* end of massive if/else that branches this function */
	
	//TODO. Can we make use of this? https://dev.mysql.com/doc/refman/8.0/en/server-system-variables.html#sysvar_unique_checks
}


/**
 * Begins a transaction.
 * 
 * @see do_sql_transaction_query()
 * @param  bool $errs_are_fatal  If true (as by default) the program aborts rather than return false. 
 * @return bool
 */
function begin_sql_transaction(bool $readonly = false, bool $errs_are_fatal = true) : bool
{
	$link = get_global_sql_link();

	try
	{
		if (!mysqli_begin_transaction($link, $readonly ? MYSQLI_TRANS_START_READ_ONLY : MYSQLI_TRANS_START_READ_WRITE))
			throw new Exception();
	}
	catch (Exception $e)
	{
		return $errs_are_fatal ? exiterror_sqlquery(mysqli_errno($link), mysqli_error($link), "(standard start transaction)") : false;
	}

	return true;
}


/**
 * Like do_sql_query, but in case of error, the transaction is rollbacked.
 * Call begin_sql_transation() first!
 * 
 * @param  string             $sql            As per do_sql_query().
 * @param  bool               $store          As per do_sql_query().
 * @param  bool               $errs_are_fatal If true (as by default) the program aborts rather than return false. 
 * @return mysqli_result|bool                 As per do_sql_query().
 */
function do_sql_transaction_query(string $sql, bool $store = true, bool $errs_are_fatal = true) /* v8: mysqli_result|bool */
{
	$r = do_sql_query($sql, $store, false);
	if (!$r)
	{
		$link = get_global_sql_link();
		$e_num = mysqli_errno($link);
		$e_str = mysqli_error($link);
		try
		{
			mysqli_rollback($link);
		}
		catch (Exception $e)
		{
			emit_sql_note('Exception in mysqli_rollback while in do_sql_transaction_query() error mode.');
		}

		if ($errs_are_fatal)
			exiterror_sqlquery($e_num, $e_str, $sql);
	}
	return $r;
}


function rollback_sql_transaction() : bool
{
	return mysqli_rollback(get_global_sql_link());
}


/**
 * Commits an ongoing transaction. 
 * 
 * @see do_sql_transaction_query()
 * @param  bool $errs_are_fatal     If true (as by default) the program aborts rather than return false. 
 * @return bool
 */
function commit_sql_transaction(bool $errs_are_fatal = true) : bool
{
	$link = get_global_sql_link();

	try
	{
		if (!mysqli_commit($link))
			throw new Exception();
	}
	catch (Exception $e)
	{
		return $errs_are_fatal ? exiterror_sqlquery(mysqli_errno($link), mysqli_error($link), "(standard commit transaction)") : false;
	}

	return true;
}


/**
 * Checks whether an SQL query has any results. NOTE: will not die if passed invalid SQL.
 *
 * @return bool   True for 1+ results, false for 0 or SQL error. 
 */
function sql_has_results(string $sql) : bool
{
	if (!($result = do_sql_query($sql, true, false)))
		return false;
	return 0 < mysqli_num_rows($result);
}


/**
 * Dumps out a reasonably-nicely-formatted representation of an
 * arbitrary SQL query result.
 * 
 * For debug purposes, or for when we have not yet written the code for a nicer layout.
 * 
 * @param  mysqli_result $result  A result returned by do_sql_query().
 * @return string                 HTML of table. 
 */ 
function print_sql_result_dump(mysqli_result $result) : string
{
	/* print column headers */
	$table = "\n\n<!-- SQL RESULT DUMP -->\n\n" . '<table class="layout-frame fullwidth"><tr>';
	for ( $i = 0, $n = mysqli_num_fields($result) ; $i < $n ; $i++ )
		$table .= "\n\t<th class=\"layout-strong\">" . mysqli_fetch_field_direct($result, $i)->name . "</th>";
	$table .= '</tr>';

	/* print rows */
	while ($r = mysqli_fetch_row($result)) 
	{
		$table .= "\n<tr>";
		foreach ($r as $c)
			$table .= '<td class="layout-fg">' . escape_html($c) . '</td>';
		$table .= '</tr>';
		
		/* stop REALLY BIG tables from exhausting PHP's allowed memory:
		 * allow this string to be 5MB long max (Even that's a push!) */
		if (5242880 <= strlen($table))
		{
			$table .= '</table>'
					. "\n"
					. '<table class="layout-frame fullwidth"><tr><th class="layout-strong">Table is too big to show, TRUNCATED!</td></tr>'
					;
			break;
		}
	}

	return $table . "\n</table>\n\n";
}


///** This function chops off the seconds from an SQL timestamp, creating something easier on the eyes. */
//function print_sql_datetime(string $timestamp) : string
//{
//	return substr($timestamp, 0, -3);
//}


/**
 * Performs an SQL query and returns the first value in the first record that results.
 * A simplification of do_sql_query() for SELECT statements that we know will return just one value. 
 * 
 * @param  string  $sql  The SQL to run.
 * @return mixed         The single value (or Boolean false for no results, or Boolean true/false if
 *                       the query wasn't a SELECT).
 *                       Test as strict comparison ( === false); SQL bools are in integer columns,
 *                       so this will always detect errors. 
 */
function get_sql_value(string $sql)
{
	$result = do_sql_query($sql);

	if (is_bool($result))
		return $result;

	switch (mysqli_num_rows($result))
	{
	case 0:
		return false;

	default:
		squawk("SQL statement `$sql` should return a single value (in get_sql_value())", E_USER_WARNING);
		/* intentional fall-through! after the error, return the first cell of the first row. */

	case 1:
		return mysqli_fetch_row($result)[0];
	}
}

/** Performs an SQL query and returns the number of results an SQL query has. */
function count_sql_results(string $sql) : int
{
	if (is_bool($result = do_sql_query($sql)))
		return 0;
	else
		return mysqli_num_rows($result);
}


/**
 * Performs an SQL query and returns an array the value of the first column per record.
 * 
 * @param  string $sql      The SQL to run.
 * @return array            The array of simplex values (string/int/float/null),
 *                          which will be empty if the query wasn't a SELECT). 
 */
function list_sql_values(string $sql) : array
{
	$list = [];

	if (!is_bool($result = do_sql_query($sql)))
	{
		while ($r = mysqli_fetch_row($result))
			$list[] = $r[0];
		mysqli_free_result($result);
		/* manual does  not mention that the func above might throw an exception, 
		   so we assume it won't (and likewise in other get/list functions in this interface) */
	}

	return $list;
}


/**
 * Creates a hash (or map) from the result of an SQL query. 
 * 
 * @param  string $sql       The SQL to run.
 * @param  string $keyfield  Field in the result to use as array keys.
 *                           It should be an integer or string field,
 *                           with unique values (unless you *want* to overwrite).
 * @param  string $valfield  Field in the result to use as array values.
 * @return array             Associative array (hash/map) mapping the 
 *                           key column to the value column. 
 */
function list_sql_values_as_map(string $sql, string $keyfield, string $valfield) : array
{
	$hash = [];

	if (!is_bool($result = do_sql_query($sql)))
	{
		while ($o = mysqli_fetch_object($result))
			$hash[$o->$keyfield] = $o->$valfield;
		mysqli_free_result($result);
	}

	return $hash;
}


/**
 * Performs an SQL query and returns an object of the first row of the result.
 * 
 * @param  string  $sql     The SQL to run.
 * @param  string  $class   String containing the name of a class to pass to mysqli_fetch_object().
 *                          If null (default), then stdClass.
 * @return object           Object, possibly of the class specified. Or null in case of no result/error.
 */
function get_sql_object(string $sql, ?string $class = null) : ?object
{
	if (is_bool($result = do_sql_query($sql)))
		return null;
	return empty($class) ? mysqli_fetch_object($result) ?? null : mysqli_fetch_object($result, $class) ?? null;
}


/**
 * Performs an SQL query and returns an array of objects (one object per row; extra object setup available
 * via the $process_object() function.
 * 
 * @param  string     $sql                The SQL to run.
 * @param  string     $keyfield           If set, then the column of this name (if present) will be used for 
 *                                        the keys of the return array. Otherwise, keys are auto-allocated integers.
 * @param  string     $class              String containing the name of a class to pass to mysqli_fetch_object().
 *                                        If null (the default), then stdClass.
 * @param  callable   $process_object     Function, taking an object of class $class, and returning the same object.
 *                                        (It's a function to process each object, not an object representing a process!)
 * @return array                          Array of objects, in order determined by the SQL query's sort. 
 *                                        (Will be an empty array if the query wasn't a SELECT or other table-yielder.) 
 */
function get_all_sql_objects(string $sql, ?string $keyfield = null, ?string $class = null, ?callable $process_object = null) : array
{
	if (is_null($class))
		$class = 'stdClass';
	
	$a = [];
	
	if (!is_bool($result = do_sql_query($sql)))
	{
		while ($o = mysqli_fetch_object($result, $class))
		{
			if ($process_object)
				$o = $process_object($o);
			if ($keyfield)
				$a[$o->$keyfield] = $o;
			else
				$a[] = $o;
		}
		mysqli_free_result($result);
	}
	
	return $a;
}


/**
 * Wrapper around mysqli_insert_id, to keep all the process-resource access in this library.
 */
function get_sql_insert_id() : int
{
	return mysqli_insert_id(get_global_sql_link());
}


/**
 * Wrapper around mysqli_affected_rows, to keep all the process-resource access in this library.
 */
function get_sql_affected_rows() : int
{
	return mysqli_affected_rows(get_global_sql_link());
}


/**
 * Check if an SQL table exists. 
 */
function is_real_sql_table(string $table) : bool
{
	$table  = escape_sql($table);
	$result = do_sql_query("show tables like '$table'");
	return 0 < $result->num_rows;
}


/** Check if a column exists in an SQL table. */
function is_real_sql_column(string $table, string $column) : bool
{
	if(!is_real_sql_table($table))
		return false;
	
	$table  = escape_sql($table);
	$column = escape_sql($column);
	return sql_has_results("show columns from `$table` like '$column'");
}


/**
 * Returns random temporary table name with 128 bits of entropy (like a uuid)
 */
function compose_sql_temp_tablename() : string
{
	$entropy = '';

	/* random int : 64 bits of entropy each time; keep going till we have 128 bits. */ 
	for ($bits = 0 ; $bits < 128; $bits += 64)
		$entropy .= dechex(random_int(PHP_INT_MIN, PHP_INT_MAX));

	return TABLE_BASENAME_TEMP . '_' . base_convert($entropy, 16, 36);
}


/**
 * Gets the size in bytes of data plus indexes for a named SQL table. 
 * 
 * (Plus a high-end estimate of 16 KB per table to allow for the .frm file, 
 * which we can't directly measure. It seems like recent MySQL has got rid of
 * .frm files in version 8, but MariaDB seems to still use them (as a cache.)
 * 
 * If $table contains a "%", then the sum of the sizes of all matching tables
 * are returned (the "like" operator is used rather than "=" or "regexp"). 
 * 
 * Note that every table size is checked using "analyze table `table`".
 * 
 * @param  string $table  Name of table (or a pattern for use with SQL LIKE).
 * @return int            Size in bytes used by table (as known to the SQL server).
 *                        Zero is returned if no tables exist matching the argument.
 */
function get_sql_table_size(string $table) : int
{
	global $Config;
	
	$table = escape_sql($table);
	
	/* update the size information using "analyze". */
	$analyse_list = '';
	$result = do_sql_query("show tables like '$table'");
	if (1 > mysqli_num_rows($result))
		return 0;
	while ($r = mysqli_fetch_row($result))
		$analyse_list .= ", `{$r[0]}`";
	mysqli_free_result($result);
	$analyse_list = substr($analyse_list, 2);
	
	do_sql_query("analyze NO_WRITE_TO_BINLOG table $analyse_list");
	/* note that without the above step, out-of-date numbers might be reported for the data length. */
	
	$sql = "select count(*) as n_tables, sum(INDEX_LENGTH) as bytes_i, sum(DATA_LENGTH) as bytes_d 
				from information_schema.TABLES 
				where TABLE_SCHEMA='{$Config->sql_schema}' and TABLE_NAME like '$table'";
	$o = mysqli_fetch_object(do_sql_query($sql));
	
	/* guestimate: 16K per table, plus sum of INDEX_LENGTH, plus sum of DATA_LENGTH. */
	return ($o->n_tables * 16384) + $o->bytes_i + $o->bytes_d;
}


/**
 * Gets the real, on-disk size of an SQL table by assessing its tablespace file info. 
 * 
 * (Plus a high-end estimate of 16 KB to allow for the .frm file, 
 * which we can't directly measure.)
 * 
 * @param  string $table    Name of table.
 * @return int              Size in bytes, or null for error. 
 */
function get_sql_table_real_size(string $table) : ?int
{
	global $Config;

	if (!can_get_sql_real_size())
		return null;

	$inno_table = get_sql_innodb_tablespaces_name();
	$table = escape_sql($table);

	/* confusingly, ALLOCATED_SIZE is the actual on-disk-size. FILE_SIZE is some abstract concept of how big it seems/ought to be. */
	return 16384 + (int)get_sql_value("select ALLOCATED_SIZE from INFORMATION_SCHEMA.`$inno_table` where NAME = '{$Config->sql_schema}/$table'");
}


/**
 * Gets the real, on-disk size of an SQL table as indicated by the filesystem. 
 * 
 * This will only work if the current user has permission to get the filesize 
 * within the server's data-directory. (Normally, in the context of a CLI script,
 * which can thus be run as root.) It also requires InnoDB file-per-table mode.
 * If there is just one single ibdata file, then this function will only measure
 * the .frm file (if any).
 * 
 * By default, MySQL / MariaDb DIRECTORIES are readable/writable only by the mysql user.
 * But FILES are readable/writable by the mysql group.
 * So for this function to work, the user account of the web daemon must be made a member
 * of the mysql group; plus, the directory for the cqpweb schema must have g+rx permission.
 * (This will be much different on Windows naturally. )
 * 
 * @param  string $table    Name of table.
 * @return int              Size in bytes, or null in case it is not possible to access
 *                          the file's size.
 */
function get_sql_table_filesystem_size(string $table) : ?int
{
	/* a note from the manual: 
	
	   ===================================================================
	   INFORMATION_SCHEMA and Privileges
	   ---------------------------------
	   Each MySQL user has the right to access these tables, but can see 
	       only the rows in the tables that correspond to objects for which 
	       the user has the proper access privileges.
	   ===================================================================
	
	       So, it IS possible to use information_schema to get information 
	       on the file location, as long as we are in file-per-table mode.
	
	   Note, though, that to access INFORMATION_SCHEMA.INNODB_DATAFILES
	   we need the PROCESS privilege. 
	 */
	
	/* our starting point. */
	$fullsize = 0;
	
	/* InnoDB: look up .ibd file location. */
	if ('innodb' == get_sql_table_engine($table))
	{
		/* if the db is in one tablespace, there's nothing we can do here. */
		if (!is_sql_file_per_table())
			return null;
		
		/* this is the .ibd file ; we need the file to be readable or we can't do anything. */
		$filepath = get_sql_table_filesystem_path($table);
		if (false === $filepath)
			return null;
//flaunt($filepath, 'filepath');
//flaunt(is_readable($filepath), 'fielpath is reaable');
//flaunt(is_readable(dirname($filepath)), dirname($filepath));
//flaunt(filesize($filepath));

		if (file_exists($filepath))
		{
			/* sometimes, we might get true above, but still not be able to stat() the fiel for its size */
			if(!is_readable($filepath))
				return null;
			$ibd_size = filesize($filepath);
		}
		else
			/* there might be no .ibd file if the table is empty. In which case, size so far is 0. */
			$ibd_size = 0;

		$fullsize += $ibd_size;
	}

	/* Now: look in schema standard location for little files and/or myisam files (myd/myi) */
	if (!is_readable($db_dir = get_sql_schema_directory()))
		return $fullsize > 0 ? $fullsize : null;

	/* if possible, add the size of the .frm file, the .isl if there is one, and the .myd/myi (for myisam)  */
	foreach (glob("$db_dir/$table.*") as $f)
		if (preg_match('~\.(isl|frm|my[di])$~i', $f) && false !== ($add = @filesize($f)))
			$fullsize += $add;

	return $fullsize;
}


/** 
 * Ascertains the engine (InnoDB/MyISAM) used for a given table. 
 * @return string             Either "innodb" or "myisam" (CQPweb only creates such tables).
 */
function get_sql_table_engine(string $table) : string
{
	$table = escape_sql($table);
	$result = do_sql_query("show table status like '$table'");
	if (1 > mysqli_num_rows($result))
		exiterror("Requested engine of a non-existent SQL table!");
	return strtolower(mysqli_fetch_assoc($result)['Engine']);
}


/**
 * Returns the number of index a table has (INCLUDING primary key).
 * @return int    Number of tables; if table doesn't exist or there is an error, program aborts.
 */
function get_sql_table_n_indexes(string $table) : int
{
	$table = escape_sql($table);
	if (!($result = do_sql_query("show indexes from `$table`")))
		exiterror("Tried to count indexes of a non-existent SQL table!");
	return mysqli_num_rows($result);
}

/**
 * Returns the directory where .frm files (and, by default, .ibd files) for the CQPWeb schema are stored.
 */
function get_sql_schema_directory(string $schema = null) : string
{
	if (is_null($schema))
	{
		global $Config;
		$schema = $Config->sql_schema;
	}
	return rtrim(get_sql_datadir(), "\\/") . '/' . $schema;
}

/**
 * This function works best on innodb tables. If $table is not InnoDB,
 * then the path to the MYD file is returned. 
 */
function get_sql_table_filesystem_path(string $table) : string
{
	global $Config;
// TODO -- all three of INNODB_TABLES, INNODB_TABLESPACES, AND INNODB_DATAFILES 
// (A) need the PROCESS privilege (GRANT PROCESS on *.* TO ...)
// (b) have old names: INNODB_SYS_TABLES, INNODB_SYS_TABLESPACES, AND INNODB_SYS_DATAFILES 

	
	$full_table_name_sql = $Config->sql_schema . '/' . escape_sql($table);
	
# old version. We can't rely on sys_datafiles any mroe, it seems to have been abolished. 
#	$filepath = get_sql_value("select PATH 
#					from `information_schema`.`INNODB_SYS_TABLES`         as t 
#					LEFT JOIN `information_schema`.`INNODB_SYS_DATAFILES` as d 
#					on t.`SPACE`=d.`SPACE` 
#					where `NAME` = '$full_table_name_sql'"
#					);
	$filepath = get_sql_value("select FILENAME
					from `information_schema`.`INNODB_SYS_TABLESPACES`
					where `NAME` = '$full_table_name_sql'"
					);
	
	if (false === $filepath)
	{
		/* we don't have the process privilege... so we just have to guess. */
		if ('innodb' == get_sql_table_engine($table))
			return rtrim(get_sql_datadir(), "\\/") . '/' . $Config->sql_schema . '/' . $table . '.ibd';
		else 
			return rtrim(get_sql_datadir(), "\\/") . '/' . $Config->sql_schema . '/' . $table . '.MYD';
	}
	
	/* relative path within standard datadir (the usual case); a full path = external tablspace */
	if ('.' == $filepath[0] && '/' == $filepath[1])
		$filepath = rtrim(get_sql_datadir(), "\\/") . substr($filepath, 1);
	
	return $filepath;
}


/**
 * More efficient than repeated calls to get_sql_table_(real)size().
 * 
 * @param  string $order  One of "ratio/name/size" to determine how the hash is ordered.
 * @return array          Associative array mapping each table name to stdClass with members file_size, allocated_size, size, ratio;
 *                        where ratio = size div-by allocated size, and file_size and alloc_size are as in I_S.TABLES,
 *                        except with the 16KB allowance for the .frm file also thrown in.
 *                        (Another member is t_name, which duplicates the array key.)
 */
function get_all_sql_table_sizes(string $order = 'ratio') : ?array
{
	global $Config;
	
	if (!can_get_sql_real_size())
		return null;
	
//	$order_sql = '';
//	if ('ratio' == $order)
//		$order_sql = 'ORDER BY ratio desc';
//	if ('name'  == $order)
//		$order_sql = 'ORDER BY t_name asc';
//	if ('size'  == $order)
//		$order_sql = 'ORDER BY size desc';
	
//	$schema_table = '`information_schema`.`TABLES`';
	/*
	$sql = "select 
				$schema_table.`TABLE_NAME`               as t_name#, 
#				16384 + $inno_table.`FILE_SIZE`          as file_size, 
#				16384 + $inno_table.`ALLOCATED_SIZE`     as allocated_size, 
#				16384 + $schema_table.`INDEX_LENGTH` + $schema_table.`DATA_LENGTH` 
#				                                         as size,
#				( CAST((16384+$schema_table.`INDEX_LENGTH`+ $schema_table.`DATA_LENGTH`) AS FLOAT)/CAST((16384+$inno_table.`ALLOCATED_SIZE`) AS FLOAT) ) 
#				                                         as ratio
			from $inno_table join $schema_table 
				on CONCAT('', $inno_table.`NAME`) = $schema_table.`TABLE_NAME`
#				$order_sql 
		";
	*/

	$status_info = get_all_sql_objects('show table status', 'Name');
	
	$size_results = [];
	
	$inno_tablespace_t   = '`information_schema`.`' . get_sql_innodb_tablespaces_name() . '`';
	
	$pattern = str_replace('_', '\\_', $Config->sql_schema);
	
	foreach(get_all_sql_objects("select * from $inno_tablespace_t  where NAME like '$pattern/%' order by NAME asc") as $ts)
	{
		$o = new stdClass;
		
		list(, $o->t_name) = explode('/', $ts->NAME);
		
//flaunt($status_info[$o->t_name]);
		
		/* skip the hidden tables for InnoDB full-text indexes (let */
		if (preg_match('/^FTS_\w+_(INDEX_[1-6]|BEING_DELETED|BEING_DELETED_CACHE|CONFIG|DELETED|DELETED_CACHE)$/', $o->t_name))
			continue;
		
		if (!isset($status_info[$o->t_name]))
		{
			squawk("Database inconsistency found: No 'show table status' entry for table `$o->t_name` !");
			continue;
		}
		$o->size           = 16384 + $status_info[$o->t_name]->Index_length + $status_info[$o->t_name]->Data_length;
		$o->file_size      = 16384 + $ts->FILE_SIZE;
		$o->allocated_size = 16384 + $ts->ALLOCATED_SIZE;
		$o->ratio          = $o->size / $o->allocated_size ;
		
		$size_results[$o->t_name] = $o;
	}
	
	unset($status_info);
	
//foreach([
//'select * from `information_schema`.`TABLES` where TABLE_SCHEMA = "cqpweb_tables" and  TABLE_NAME = "lgcurve_datapoints"',
//'select * from `information_schema`.`INNODB_SYS_TABLESPACES` where NAME = "cqpweb_tables/lgcurve_datapoints"', 
//'show table status like "lgcurve\_datapoints"'
//] as $sql)
//{
//	flaunt($sql);
//	$result = do_sql_query($sql);
//	flaunt(mysqli_fetch_object($result));
//}
	return $size_results;
//	return get_all_sql_objects($sql, 't_name');
}


/**
 * NB: a "real_size" means one derived from the tablespace stats. 
 */
function can_get_sql_real_size() : bool
{
	static $has_allocated_size   = false;
	static $has_file_size        = false;
	static $grant_to_read_given  = false;
	static $inno_table           = null;
	
	if (!is_sql_file_per_table())
		return false;
	
	/* check conditions for knowing the real file size. */
	if (empty($inno_table))
	{
		$inno_table = '`INFORMATION_SCHEMA`.`' . get_sql_innodb_tablespaces_name() . '`';
		
		$result = do_sql_query("select `NAME` from $inno_table limit 1", true, false);
		if (false === $result || !($grant_to_read_given = (0 < mysqli_num_rows($result))))
			return false;
		/* NB, it is apparently the "PROCESS" privilege that is needed to be able to query this table. 
		 * This little test query determines whether we have it. */
		
		$result = do_sql_query("show columns from $inno_table LIKE 'ALLOCATED_SIZE'");
		if (!($has_allocated_size = (0 < mysqli_num_rows($result))))
			return false;
		
		$result = do_sql_query("show columns from $inno_table LIKE 'FILE_SIZE'");
		if (!($has_file_size = (0 < mysqli_num_rows($result))))
			return false;
		
		return true;
	}
	
	/* check cached conditions. */
	return ( $has_allocated_size && $has_file_size && $grant_to_read_given );
}


/**
 * The table in the INFORMATION_SCHEMA DB that contains file sizes has two different names.
 * It could be INNODB_TABLESPACES, or INNODB_SYS_TABLESPACES.
 * This function checks the server version so that we use the correct name.
 * The change was made, I believe, in MySQL v8.0. MariaDB hasn't done it yet.
 * 
 * @return  string   Name of a table within INFORMATION_SCHEMA.
 */
function get_sql_innodb_tablespaces_name() : string
{
	$inno_table = 'INNODB_TABLESPACES';
	list($major_v) = explode('.', $server = mysqli_get_server_info(get_global_sql_link()));

	/* less than version 8, or any version (so far) of MariaDB: use old name */
	if (8 > (int)$major_v || preg_match('/MariaDB/i', $server))
		$inno_table = 'INNODB_SYS_TABLESPACES';

	return $inno_table;
}


/**
 * Ascertains whether InnoDB is in file-per-table mode. 
 * 
 * @return bool
 */
function is_sql_file_per_table() : bool
{
	return 'ON' == mysqli_fetch_row(do_sql_query("show variables like 'innodb_file_per_table'"))[1];
}


function optimise_sql_table(string $table) : bool
{
	$table = escape_sql($table);
	$success = true;
	foreach(get_all_sql_objects("optimize NO_WRITE_TO_BINLOG table `$table`") as $o)
		if ('status' == $o->Msg_type && 'OK' != $o->Msg_text)
			$success = false;
	return $success;
}


function optimise_all_sql_tables() : void
{
	$result = do_sql_query("show tables");
	while ($r = mysqli_fetch_row($result))
	{
		emit_sql_note(date(DATE_RFC2822) . "\t(optimise {$r[0]}...)");
		optimise_sql_table($r[0]);
	}
}


/**
 * Get the path to the data directory of the SQL server. 
 */
function get_sql_datadir() : string
{
	return get_sql_value("select @@datadir");
}


/**
 * Deletes an SQL table, as long as it is not one of the system tables.
 * 
 * This function is intended to allow cleanup of stray tables.
 * 
 * Better than using "drop table if exists" in the raw. 
 * 
 * @param string $table  Table name.
 */
function drop_sql_table(string $table) : bool
{
	$table = escape_sql($table);

	$not_allowed = list_sql_system_tables();

	if (!isset($not_allowed[$table]))
		return do_sql_query("drop table if exists `$table`");
	else
		return false;
}


/**
 * Checks the SQL daemon version, and aborts the program if it is too old for our needs.
 * 
 * This is called on installation, and on some upgrades - basically whenever FULLTEXT
 * index might be needed. The versions given are those that have an InnoDB engine
 * that supports fulltext index (MySQL 5.6, MariaDB 10.0.5).
 */
function abort_on_ancient_sql_server() : void
{
	/* 
	 * Very, very old MySQL / MariaDB don't support fulltext indexes in InnoDB.
	 * CQPweb doesn't support those versions of MySQL / MariaDB.
	 */
	$version = mysqli_get_server_info(get_global_sql_link());
	if (preg_match('/-mariadb-/i', $version))
	{
		/* mariadb: need 10.0.5 */
		$version = preg_replace('/^5\.5\.5-/', '', $version); /* hack 5.5.5 prefix may be present. */
		list($major, $minor, $incr) = explode('.', explode('-', $version, 2)[0], 3);
		if ( !($major > 10 || ($major == 10 && $minor >= 1) || ($major == 10 && $incr >= 5) ) )
			exiterror("The SQL server (MariaDB $major.$minor.$incr) is too old to run CQPweb. Please upgrade MariaDB.");
	}
	else 
	{
		/* mysql: need 5.6 */
		list($major, $minor, $incr) = explode('.', explode('-', $version, 2)[0], 3);
		if ( ! ($major > 5 || ($major == 5 && $minor >= 6)) )
			exiterror("The SQL server (MySQL $major.$minor) is too old to run CQPweb. Please upgrade MySQL.");
	}
}





/* 
 * ==========================
 * process-tracking functions 
 * ==========================
 */


/** 
 * Checks for maximum number of concurrent processes of the sepcified type;
 * returns true if there is space for another process, false if there is not.
 * 
 * @param  string $process_type  Short-string representation of the kind of process we are looking for.
 * @return bool
 */
function check_sql_max_processes(string $process_type) : bool
{
	global $Config;

	$result = do_sql_query("select process_id as pid from system_processes where process_type = '" . escape_sql($process_type) . "'");

	$current_processes = mysqli_num_rows($result);

	if ($current_processes >= $Config->sql_process_limit[$process_type])
	{
		/* check whether there are dead entries in the system_processes table */
		$dead_processes = 0 ;

		/* check each process for aliveness */
		while($o = mysqli_fetch_object($result))
			if (!os_process_alive($o->pid))
			{
				/* the pid was NOT found on the list from the OS */
				$dead_processes++;
				unregister_sql_process($o->pid);
			}
		if ($dead_processes > 0)
			return true;            /* the list was full, but 1+ process was found to be dead */
		else
			return false;           /* the list was full, and no dead processes */
	}
	else
		return true;                /* the list was not full */
}


/** 
 * Adds the current instance of PHP's process-id to a list of concurrent big SQL processes.
 */
function register_sql_process(string $sql_table, string $process_type) : void
{
	$sql_table = escape_sql($sql_table);
	$process_type = escape_sql($process_type);
	$process_id = getmypid();
	$begin_time = time();

	do_sql_query("insert into system_processes ( table_name,   begin_time,   process_type,   process_id )
	                                values     ('$sql_table', $begin_time, '$process_type', $process_id )" );
}
// TODO radical change not possible ebcause we need to use this func for freqtables as well at present; get round to that at some point!


/** Declares a process run by the current script complete; removes it from the list of db processes */
function unregister_sql_process(?int $process_id = null) : void
{
	do_sql_query("delete from `system_processes` where `process_id` = " . ($process_id ?? getmypid()) );
}



/*
 * -----------------
 * Timezone and misc
 * -----------------
 */


/** 
 * Set the session timezone to a particular n of hours +/- UTC. 
 * 
 * @param  string|int    An integer number of hours between 24 and -24,
 *                       OR strings "UTC" or "GMT" (both equiv to integer 0).
 * @return bool          True/false for success/failure. 
 */
function set_sql_session_timezone(/* string|int */ $utc_offset) : bool
{
	/* validation!!! */
	if (is_string($utc_offset))
	{
		$which = strtoupper($utc_offset);
		if (! ('UTC'==$which || 'GMT'==$which) )
			return false;
		$zone = '+00:00';
	}
	else if (is_int($utc_offset))
	{
		if ($utc_offset > 24 || $utc_offset < -24)
			return false;
		$zone = 0 > $utc_offset ? '-' : '+';
		$zone .= sprintf("%02d", $utc_offset);
		$zone .= ':00';
		/* note does not allow fractional TZs - India, Nepal inter alia */
	}
	else
		return false;

	do_sql_query("set time_zone = '$zone'");
	return true;
}


/** Return the session timezone to SYSTEM, which is the default. */
function unset_sql_session_timezone() : bool
{
	do_sql_query("set time_zone = 'SYSTEM'");
	/* note it's only the *session* timezone we've touched. 
	 * so no real problem if the above is not the original setting. */
	return true;
}


/** 
 * Tests whether an SQL timestamp contains a zero-ish value
 * (i.e., timestamp never got set to the present).
 * 
 * @param  string $timestamp   An SQL timestamp.
 * @return bool                True if it's zero-ish, otherwise false.
 */
function sql_timestamp_is_zero(string $timestamp) : bool
{
	$test = substr($timestamp, 0, 4);
	return ('0000' == $test || '1970' == $test);
}


/**
 * MySQL / MariaDB timestamps are rendered as date-time strings including seconds.
 * To make them more like the way CQPweb renders them,
 * this function reformats the SQL output of a timestamp field.
 * Namely, it chops off the seconds from the SQL timestamp,
 * creating something easier on the eyes
 *
 * If the argument is the zero-timestamp (i.e. some time on Jan 1 1970),
 * the zero string - default "(unrecorded)", but can be overridden by the
 * second parameter - is returned instead.
 *
 * @param  string $timestamp      Input timestamp (normally rendered timestamp field from SQL database).
 * @param  string $show_zero_as   String to return for zero timestamp; default "(unrecorded)".
 * @return string
 */
function render_sql_timestamp(string $timestamp, string $show_zero_as = '(unrecorded)') : string
{
	static $month_map = [
			'-01-' => '-Jan-', '-05-' => '-May-', '-09-' => '-Sep-',
			'-02-' => '-Feb-', '-06-' => '-Jun-', '-10-' => '-Oct-',
			'-03-' => '-Mar-', '-07-' => '-Jul-', '-11-' => '-Nov-',
			'-04-' => '-Apr-', '-08-' => '-Aug-', '-12-' => '-Dec-',
	];

	return sql_timestamp_is_zero($timestamp) ? $show_zero_as : strtr(substr($timestamp, 0, -3), $month_map);
}


/**
 * Get the collation to use for comparison of handle strings.
 * 
 * @param  bool   $fuzzy  If true, case folding will be used. Default false.
 *                        Handles are typically case-sensitive, so false is 
 *                        usually what you want.
 * @return string         An SQL collation for the ASCII charset.
 */
function get_sql_handle_collation(bool $fuzzy = false) : string
{
	return ($fuzzy ? 'ascii_general_ci' : 'ascii_bin');
}



/* ==================================================================================== SQL type definition funcs */


/** 
 * Returns a copy of the massive list of "meaningful" SQL types out of which the DB is built;
 * or, alternatively, one specific member
 * 
 * @param  string         $which  Optional variable name e.g. 'strlen_sql_table', 'type_handle_key'.
 * @return string|array           Single value - SQL col def string - if $which was given;
 *                                null if no such semantic SQL type as $which exists. 
 *                                Otherwise, an array mapping the names of the semantic SQL types 
 *                                to their concrete implementation.
 */
function get_sql_type_definitions(?string $which = null) /* php 8 TODO : string|array */
{
	static $defs = null;
	if (is_null($defs))
		$defs = setup_array_of_sql_type_definitions();

	/* if one type was specified, return it. If not, return 'em all. */
	if (is_null($which))
		return $defs;

	return $defs[$which] ?? null;
}


/** 
 * Sets up the "semantic" types for the SQL DB so as to insulate all SQL table creation code 
 * around the system from the precise implementation details; text types are defined using
 * variable collations for utf8mb4, engineered for best available performance on both newer 
 * MySQL and older MySQL as well as MariaDB.
 *
 * @return array  Associative array, mapping semantic types to SQL column-def implementations.
 */
function setup_array_of_sql_type_definitions()
{
	/*
	 * STRING FIELD LENGTHS TO USE
	 * ===========================
	 * 
	 * Long string (for names, descriptions, etc) - varchar 255. (Why not 1024?)
	 * ===========
	 * 
	 * Handles 
	 * =======
	 * ... are informed by the limits of MySQL/MariaDB. Most table/column identifiers are limited to 64 chars.
	 * ... are all possibly keys, so subject to the ultimate limit of 767 characters (InnoDB max index length).
	 * 
	 *  - the corpus:      20  (as needs to be a sub-part of a table name)
	 *  - p-attributes:    20  (also need to be a sub-part of a table name)
	 *  - s-attributes:    64  (as may need to be a column name if text metadata is imported from xml)
	 *  - username:        64  TODO raise to 191/255; eventually, do not force to be handles. 
	 *  - metadata fields: 64  (as may need to be a column name)
	 *  - metadata values: 200 (as they may need to be part of a key made up of multiple varchars)   TODO: if so, then we neeed to use prefixes. 
	 *  - unique item ID:  255 (as they may need to be a key on their own, but only in an ASCII context) 
	 *  
	 *  See also constant definitions in environment.php
	 */

	$strlen_sql_table    = 64; // TODO define a global const for this
	$strlen_corpus       = HANDLE_MAX_CORPUS;
	$strlen_annotation   = HANDLE_MAX_ANNOTATION;
	$strlen_xml          = HANDLE_MAX_XML;
	$strlen_field        = HANDLE_MAX_FIELD;
	$strlen_category     = HANDLE_MAX_CATEGORY;
	$strlen_item_id      = HANDLE_MAX_ITEM_ID;
	$strlen_general      = NONHANDLE_MAX_STRING;     /* no especial reason to limit L of strings that don't have to be indexed (without a substring prefix) */
	$strlen_username     = NONHANDLE_MAX_USERNAME;
	$strlen_general_ixed = NONHANDLE_MAX_INDEX;

	/* strings containing data rather than descriptions should be collated by binary comparison */
	$collate_for_qdata   = deduce_best_sql_bin_collation();

	/* this is the "general" text - for descriptions, etc. Corpora can set their textual data cols (e.g. in freqlists) to have other combos. */ 
	$collate_for_text    = get_best_sql_collation(false, false);
	/* note that the get function uses "deduce" if the system_info table doesn't exist yet */

	$charset_for_qdata   = "CHARSET utf8mb4 collate $collate_for_qdata";
	$charset_for_text    = "CHARSET utf8mb4 collate $collate_for_text"; 

	$charset_for_handle  = "CHARSET ascii COLLATE ascii_bin";


	$timestamp_zero = '1970-01-01 00:00:01';
	/* IMPORTANT NOTE: this cannot be used unless "set time_zone = '+00:00'" has been run first.
	 * MySQL/MariaDB always timezone converts things going into a timestamp field, so if we're on 
	 * BST (or whatever), we'll get a wrong zero-date. Or, if the TZ-conversion pushes it back into
	 * 1969, we might even get an error, because timestamps can only go down to Unixtime = 1 second,
	 * and no lower (that's why zero time is 1 sec past midnight rather than midnight itself). */

	/* nb, the 3 key types DO NOT cover primary/foreign keys that are varchar. Of which many do persist. See $type_handle_key. */
	$type_primary_key_id      = 'int unsigned NOT NULL AUTO_INCREMENT';
	$type_primary_key_id_big  = 'big' . $type_primary_key_id;
	$type_foreign_key_id      = 'int unsigned NOT NULL';
	$type_foreign_key_nullable_id
	                          = 'int unsigned default NULL';                            /* a foreign key that might be empty. */
	$type_bool_falsy          = 'tinyint(1) NOT NULL default 0';                        /* boolean, false by default */
	$type_bool_truthy         = 'tinyint(1) NOT NULL default 1';                        /* boolean, true by default */
	$type_unixtime            = 'int unsigned NOT NULL default 0';                      /* n of seconds since 1970; or, a duration in seconds */
	$type_datatype            = 'tinyint(2) NOT NULL default '.METADATA_TYPE_NONE;      /* one of the METADATA_ constants */
	$type_datatype_safe       = 'tinyint(2) NOT NULL default '.METADATA_TYPE_FREETEXT;  /* one of the METADATA_ constants; safe default */
	$type_symbolic_const      = 'tinyint(2) unsigned NOT NULL default 0';               /* misc constants. We assume the 0 value is unknown/error/summat suitable. */
	$type_bitwise_const       = 'int unsigned NOT NULL default 0';                      /* constants which need to be joined bitwise (so more bytes needed). */
	$type_sequence_order      = 'smallint unsigned NOT NULL default 0';                 /* represents order in some sequence. */
	$type_nondata_string      = "tinytext $charset_for_text";
	$type_nondata_text        = "text $charset_for_text";
	$type_qdata_string        = "varchar($strlen_general) $charset_for_qdata default ''";
	$type_qdata_text          = "text $charset_for_qdata";
	$type_savename            = "varchar($strlen_general) $charset_for_text default ''" ;
	$type_n_cpos_bytes        = 'bigint unsigned NOT NULL default 0';                   /* for counts of tokens, types, bytes (can exceed 4 billion) */
	$type_n_objects           = 'int unsigned NOT NULL default 0';                      /* for counts of things like texts, speakers etc. */
	$type_date_historic       = 'timestamp NOT NULL default CURRENT_TIMESTAMP';         /* for unmodifiable timestamps */
	$type_date_tracker        = 'timestamp NOT NULL default CURRENT_TIMESTAMP on update CURRENT_TIMESTAMP';         /* auto-updating timestamps; default to zero */
	$type_date_zero           = 'timestamp NOT NULL default "'.$timestamp_zero.'"';     /* manually modifiable timestamps, with a zero default */
//TODO: think carefully about tracker versus zero....a SEMANTIC "touch" is not necessarily the same as "on update ". 
	$type_datetime_lo         = 'date default NULL';
	$type_datetime_hi         = 'datetime(0) default NULL';
	$type_histdate_lo         = 'char(5) default NULL CHARSET ascii COLLATE ascii_bin';
	$type_histdate_hi         = 'char(9) default NULL CHARSET ascii COLLATE ascii_bin';
	$type_sql_table_name      = "varchar($strlen_sql_table) $charset_for_handle NOT NULL";

	$type_qmode               = "enum ('cqp', 'sq_case', 'sq_nocase', 'uploaded', 'operation') $charset_for_handle NOT NULL";
	$type_linefeed            = "enum ('au', 'a', 'd', 'da') $charset_for_handle NOT NULL";

	$type_handle_key              = new stdClass;  
	/* primary or foreign key string IDs; if foreign, referencing a handle that can't be NULL */
	$type_handle_key->corpus      = "varchar($strlen_corpus)     $charset_for_handle NOT NULL"; 
	$type_handle_key->annotation  = "varchar($strlen_annotation) $charset_for_handle NOT NULL"; 
	$type_handle_key->xml         = "varchar($strlen_xml)        $charset_for_handle NOT NULL"; 
																							// need t change datatype in user_info AND flip all foreign keys to IDs.
	$type_handle_key->username    = "varchar($strlen_username)   $charset_for_handle NOT NULL"; // for noiw .....
	$type_handle_key->field       = "varchar($strlen_field)      $charset_for_handle NOT NULL"; 
	$type_handle_key->category    = "varchar($strlen_category)   $charset_for_handle NOT NULL"; 
	$type_handle_key->item_id     = "varchar($strlen_item_id)    $charset_for_handle NOT NULL";

	/* key string IDs that are references that are capable of being empty, IE NULL */
	$type_handle_ref = clone $type_handle_key;
	foreach(['corpus','annotation','xml','username','field','category'/*,'savename'*/,'item_id'] as $k)
		$type_handle_ref->$k = str_replace('NOT NULL', 'default NULL', $type_handle_ref->$k);


	/* gather all the many variables above into an export array */ 
	$export = []; 
	foreach(get_defined_vars() as $varname => $val)
		if (preg_match('/^(type|strlen|charset|collate|timestamp)_/', $varname))
			$export[$varname] = $val;
	return $export;

	/* following stops Eclipse warning that the vars are unused, but is unreachable. */
fakejump:
	unset(
			$strlen_general_ixed, 
			$type_primary_key_id_big,
			$type_foreign_key_id,
			$type_foreign_key_nullable_id,
			$type_bool_falsy,
			$type_bool_truthy,
			$type_unixtime,
			$type_datatype,
			$type_datatype_safe,
			$type_symbolic_const,
			$type_bitwise_const,
			$type_sequence_order,
			$type_nondata_string,
			$type_nondata_text,
			$type_qdata_string,
			$type_qdata_text,
			$type_savename,
			$type_n_cpos_bytes,
			$type_n_objects,
			$type_date_historic,
			$type_date_tracker,
			$type_date_zero,
			$type_datetime_lo,
			$type_datetime_hi,
			$type_histdate_lo,
			$type_histdate_hi,
			$type_sql_table_name,
			$type_qmode,
			$type_linefeed,
	);


}


/**
 * Gets the appropriate definition for an SQL column that can contain values of the given datatype.
 * 
 * @param  int     $datatype  A METADATA_TYPE constant.
 * @return string             An SQL definition string for CREATE TABLE purposes.  
 */
function get_sql_type_for_metadata_value($datatype)
{
	static $sqlmap = null;
	if (empty($sqlmap))
		$sqlmap = get_sql_type_definitions();

	switch ($datatype)
	{
	case METADATA_TYPE_CLASSIFICATION: return $sqlmap['type_handle_ref']->category;
		// TODO, classifications will be enums, but do they need to be loaded as a str first?? Yes likely.
	case METADATA_TYPE_FREETEXT      : return $sqlmap['type_nondata_text'];
	case METADATA_TYPE_IDLINK        : return $sqlmap['type_handle_ref']->item_id;
	case METADATA_TYPE_UNIQUE_ID     : return $sqlmap['type_handle_ref']->item_id;
	case METADATA_TYPE_DATETIME_LO   : return $sqlmap['type_datetime_lo'];
	case METADATA_TYPE_DATETIME_HI   : return $sqlmap['type_datetime_hi'];
	case METADATA_TYPE_HISTDATE_LO   : return $sqlmap['type_histdate_lo'];
	case METADATA_TYPE_HISTDATE_HI   : return $sqlmap['type_histdate_hi'];
	default: 
		exiterror('Critical error: SQL for metadata type requested where no SQL definiton exists.');
	}
}


/**
 * Returns a flat array containing the names of CQPweb's internal system tables as in sql-definitions.
 */
function list_sql_system_tables() : array
{
	return array(
			'alignment_info',
			'annotation_info',
			'annotation_mapping_tables',
			'annotation_template_info',
			'annotation_template_content',
			'catdesc_template_info',
			'catdesc_template_content',
			'catquery_codes',
			'corpus_categories',
			'corpus_info',
			'corpus_metadata_variable',
			'embedded_pages',
			'idlink_fields',
			'idlink_values',
			'lgcurve_info',
			'lgcurve_datapoints',
			'metadata_template_info',
			'metadata_template_content',
			'plugin_activations',
			'plugin_registry',
			'query_history',
			'saved_catqueries',
			'saved_dbs',
			'saved_freqtables',
			'saved_matrix_info',
			'saved_matrix_features',
			'saved_queries',
			'saved_restrictions',
			'saved_subcorpora',
			'system_info',
			'system_longvalues',
			'system_messages',
			'system_processes',
			'text_metadata_fields',
			'text_metadata_values',
			'user_captchas',
			'user_colleague_grants',
			'user_colleague_links',
			'user_cookie_tokens',
			'user_grants_to_users',
			'user_grants_to_groups',
			'user_groups',
			'user_info',
			'user_installer_processes',
			'user_macros',
			'user_memberships',
			'user_privilege_info',
			'user_render_cache',
			'xml_info',
			'xml_values',
			'xml_template_info',
			'xml_template_content',
			'xml_visualisations',
	);
}


/*
 * Analyse a create statement to count all the char and varchar column widths.
 */




/* ==================================================================================== utf8mb4 stuff follows. */


/**
 * Returns a list of the collations available on your SQL server for utf8mb4.
 * 
 * @return array    Array of SqlMb4Collation objects.
 */
function available_sql_collations() : array
{
	static $list = null;

	if (is_null($list))
	{
		$list = [];

		/* relevant collates EITHER begin with an explict "utf8mb4" OR with a declared UCA version;
		   since all we can do is use "like" here, we need to do two different queries  */
		$result = do_sql_query("show collation like 'utf8mb4%'");
		while ($o = mysqli_fetch_object($result, 'SqlMb4Collation'))
			$list[$o->collate] = $o;
		/* no I **DON'T** know why the leading % appears necessary here. It just is. */
		$result = do_sql_query("show collation like '%uca1400%'");
		while ($o = mysqli_fetch_object($result, 'SqlMb4Collation'))
			$list[$o->collate] = $o;

		/* change to true for debug */
		if (false)
			view_debug_list_of_sql_collations($list);
	}

	return $list;
}


/** debug function: prints out a collation list, first as received, then sorted. */
function view_debug_list_of_sql_collations(array $list) : void
{
	echo "KEY:   CS = Case Sensitivity, AS = Accent Sensitivity, PS = Pads Spaces [IE trailing spaces have no effect)\n\n";

	echo "\nID                            VERS      CS\tAS\tPS \n";
	foreach($list as $c)
	{
		$id = str_pad($c->collate, 30);
		$vers = str_pad($c->unicode_version_string, 10);
		$cs = $c->case_sensitive   ? 'Y' : 'N';
		$as = $c->accent_sensitive ? 'Y' : 'N';
		$np = $c->ignore_trailing_space ? 'Y' : 'N';
		echo "$id$vers$cs\t$as\t$np\n";
	}

	if (PHP_SAPI == 'cli')
	{
		echo "Enter to continue....";
		fgets(STDIN);
	}

	usort($list, 'SqlMb4Collation::compare');
	echo "\nID                            VERS      CS\tAS\tPS \n";
	foreach($list as $c) 
	{
		$id = str_pad($c->collate, 30);
		$vers = str_pad($c->unicode_version_string, 10);
		$cs = $c->case_sensitive   ? 'Y' : 'N';
		$as = $c->accent_sensitive ? 'Y' : 'N';
		$np = $c->ignore_trailing_space ? 'Y' : 'N';
		echo "$id$vers$cs\t$as\t$np\n";
	}

	if (PHP_SAPI == 'cli')
	{
		echo "Enter to continue....";
		fgets(STDIN);
	}
}


/**
 * Returns the name of the best available collation from the system_info
 * table - or calls the deduce_ function ofthe same signature if it's not available.
 * 
 * Accent sensitivity might not be matched. 
 * If this is a concern, check the out-param. 
 * 
 * @param bool $case_sensitive         Collation must be case sensitive.
 * @param bool $accent_sensitive       Collation must be accent sensitive.
 * @param bool $match_found            Optional out-param: set to true if both 
 *                                     criteria were matched, otherwise to false.
 *                                     If a criterion is unmatched, it will be 
 *                                     accent sensitivity; case sensitivity is 
 *                                     always matchable. 
 */
function get_best_sql_collation(bool $case_sensitive, bool $accent_sensitive, ?bool &$match_found = null) : string 
{
	/* if the table is not yet set up, or the settings haven't been filled in yet */
	if ( !sql_has_results("show tables like 'system_info'") || !sql_has_results("select value from system_info where setting_name = 'best_collate_updated'") )
		return deduce_best_sql_collation($case_sensitive, $accent_sensitive, $match_found);

	$key = 'a' . ($accent_sensitive ? 's' : 'i') . '_' . 'c' . ($case_sensitive ? 's' : 'i');

	$match_found = (bool)get_sql_value("select `value` from `system_info` where `setting_name` = 'best_collate_{$key}_fullmatch'");
	return get_sql_value("select `value` from `system_info` where `setting_name` = 'best_collate_$key'");
}


/**
 * Insert the best collations into system_info. This function should be called on setup. 
 */
function register_all_best_sql_collations() : void
{
	/* just to be certain */
	do_sql_query("delete from system_info where setting_name like 'best_collate_%'");

	$full_match = null;

	foreach( ['as_cs', 'as_ci', 'ai_cs', 'ai_ci'] as $key )
	{
		$coll = deduce_best_sql_collation( 's' == $key[4] , 's' == $key[1] , $full_match);
		$fm   = (int) $full_match;
		do_sql_query("insert into `system_info` (`setting_name`, `value`) values ('best_collate_$key', '$coll'), ('best_collate_{$key}_fullmatch', '$fm')");
	}

	do_sql_query('insert into `system_info` (setting_name, value) values ("best_collate_updated", "' . @date(CQPWEB_UI_DATE_FORMAT) . '") ');
}


/**
 * Check whether a stored best collation is up-to-date.
 * 
 * If false, then presumably the sql server version has changed, and the best collate should be updated.
 * (This is NOT done automatically.)
 */
function check_best_sql_collate_up_to_date(bool $case_sensitive, bool $accent_sensitive) : bool
{
	/* if the table is not yet set up, or the settings haven't been filled in yet */
	if ( !sql_has_results("show tables like 'system_info'") || !sql_has_results("select value from system_info where setting_name = 'best_collate_updated'") )
		return false;
	
	/* because of above check, we know that there are best_collate settings stored. */
	$then = get_best_sql_collation($case_sensitive, $accent_sensitive);
	$now  = deduce_best_sql_collation($case_sensitive, $accent_sensitive);
	
	return $then == $now;
}


/**
 * Returns the name of the best available utf8mb4 binary collation.
 * 
 * This may, or may not, yield the same as deduce_best_sql_collation(true, true)
 */
function deduce_best_sql_bin_collation() : string
{
	$list = available_sql_collations();
	foreach($list as $k => $o)
		if (!$o->is_bin)
			unset($list[$k]);
	usort($list, 'SqlMb4Collation::compare');
	
	$best = array_pop($list);
	return $best->collate;
}

/**
 * Returns the name of the best available collation.
 * If the server is old enough, accent sensitivity might not be
 * matched. If this is a concern, check the out-param. 
 * 
 * @param  bool   $case_sensitive         Collation must be case sensitive.
 * @param  bool   $accent_sensitive       Collation must be accent sensitive.
 * @param  bool   $match_found            Optional out-param: set to true if both 
 *                                        criteria were matched, otherwise to false.
 *                                        If a criterion is unmatched, it will be 
 *                                        accent sensitivity; case sensitivity is 
 *                                        always matchable. 
 * @return string
 */
function deduce_best_sql_collation(bool $case_sensitive, bool $accent_sensitive, ?bool &$match_found = null) : string
{
	//if problems  with this fubnc, change commented-out lines to squawks.
// echo "looking for cs/$case_sensitive as/$accent_sensitive        ...   ";
	$list = available_sql_collations();
	
// echo "started with ", count($list) , " collations\n";
	 
	foreach ($list as $k => $o)
		if ($o->case_sensitive !== $case_sensitive || $o->accent_sensitive !== $accent_sensitive)
//		{
// echo "unsetting collation {$o->collate}";
// if ($o->case_sensitive !== $case_sensitive) echo "\tbecause case_sensitive does not match (", (int)$o->case_sensitive, ")\n"; else echo "\tbecause accent_sensitive does not match (", (int)$o->accent_sensitive, ")\n"; 
			unset($list[$k]);
//		}
// echo "list reduced to ", count($list) , " collations\n";
	
	/* nothing left? We must be working with really old SQL server. */
	if (empty($list))
	{
// echo "relaxing the condition by ignoring accent sensitive..... \n";
		$match_found = false;
		$list = available_sql_collations();
		foreach ($list as $k => $o)
			if ($o->case_sensitive !== $case_sensitive )
//			{
// echo "\t\tunsetting collation {$o->collate} because case_sensitive does not match \n"; 
				unset($list[$k]);
//			}
// echo "list NOW reduced to ", count($list) , " collations\n";
	}
	else
		/* otherwise, we found at least ONE collation matching both criteria */
		$match_found = true;
	
	/* so now: we want the best available of the options that survive. */
// echo "\n\nwhat's left:"; foreach ($list as $c) echo " $c->collate";
	usort($list, 'SqlMb4Collation::compare');
	/* this sorts from worst to best */
	
	$best = array_pop($list);
// echo "\n\tsorting the list put {$best->collate} on top.\n";
	return $best->collate;
}


/**
 * Use on the command line to find out what the "best" collations of your SQL server are.
 *
 * @param  bool    $echo_outcome   If true, informative text is printed. It's always returned.
 * @return string                  Monospace-printable table of info.
 */
function expound_best_sql_collations(bool $echo_outcome = false) : string
{
	$full_match = null;

	/*                                              CS?     AS?   */
	$best_as_cs = str_pad(deduce_best_sql_collation(true  , true  , $full_match), 29);
	$fm_as_cs   = $full_match ? 'Y' : 'N';

	$best_as_ci = str_pad(deduce_best_sql_collation(false , true  , $full_match), 29);
	$fm_as_ci   = $full_match ? 'Y' : 'N';

	$best_ai_cs = str_pad(deduce_best_sql_collation(true  , false , $full_match), 29);
	$fm_ai_cs   = $full_match ? 'Y' : 'N';

	$best_ai_ci = str_pad(deduce_best_sql_collation(false , false , $full_match), 29);
	$fm_ai_ci   = $full_match ? 'Y' : 'N';

	$report = <<<END_TEXT
	
		======================================================================================
		Diac-s'tive | Case-s'tive | Flag |          Best available collation     | Full match?
		======================================================================================
		YES         | YES         |      | (as_cs)  $best_as_cs| $fm_as_cs
		YES         | NO          | %c   | (as_ci)  $best_as_ci| $fm_as_ci
		NO          | YES         | %d   | (ai_cs)  $best_ai_cs| $fm_ai_cs
		NO          | NO          | %cd  | (ai_ci)  $best_ai_ci| $fm_ai_ci
		======================================================================================
	
	
	END_TEXT;

	if ($echo_outcome)
		echo $report;

	return $report;
}


/**
 * This class stores information about one available utf8mb4 collation.
 * It also allows them to be compared for "goodness" (in asc order) using the static compare method.
 *
 * Comments on this class use the abbreviations [as/ai/cs/ci] for "accent/case sensitive/insensitive".
 */
class SqlMb4Collation
{
	/* variables that come from the SQL output that this class refers to (these are chomped up and not used externally) */
	private $Id;
	private $Collation;
	private $Charset;
	private $Default;
	private $Compiled;
	private $Sortlen;


	/* our own variables */

	public int    $id;                           /**< Integer identifier */
	public string $collate;                      /**< String identifier (name as used with COLLATE) */
	public bool   $default_for_charset;          /**< true if this collation is the default for its character set. */

	public string $unicode_version_string;       /**< Unicode version (for printing) */
	public int    $unicode_version_sort;         /**< Unicode version (sortable integer) */

	public bool   $case_sensitive;               /**< true = [cs], false = [ci] */
	public bool   $accent_sensitive;             /**< true = [as], false = [ai] */
	public bool   $ignore_trailing_space;        /**< true = PAD SPACE, false = NO PAD */

	public string $language = '';                /**< empty string if not a specific lang. No attempt to standardise language names/codes. */
	public bool   $is_general = false;           /**< ie, it's utf8mb4_general_* rather than utf8mb4_unicode_* or a language. */
	public bool   $is_unicode = false;           /**< ie, it's utf8mb4_unicode_* rather than utf8mb4_general_* or a language. */
	// TODO. "unicode" used to mean the plain-old UCA was used. It no longer means that, since many language-specific collates now use the UCA in part.
	// And many non-language-specific collations for unicode data lack the word "unicode" as in the above examples.
	// The field above now purely symbolises the word "_unicode_" appearing in the name, which means less and less these days.
	// consider whether it might be worth devaluing, or even getting rid of completely, this criterion as a basis for picking collates.
	// (look at the comparison function: $is_unicode is given a LOT of weight.)

	public bool   $is_bin = false;               /**< was it "bin"? to distinguish ai_ci from _bin.  */
	public bool   $is_compatibility = false;     /**< compatibilty collates are not as good as their "new" equivs */
	public bool   $accent_is_explicit = false;   /**< Was [as/ai] explicit (true, incl. via "bin"), or implicit (false)? */

	/** mapper from elements of the collate string to the unicode version they imply; 
	 *  the target value is a tuple of version string and sortable integer. */
	public static $unicode_version_map = [
			/*
			 * From the MySQL manual:
			 * ======================
			 * Unicode collations based on UCA versions higher than 4.0.0 include the 
			 * version in the collation name. Examples:
			 *  - utf8mb4_unicode_520_ci is based on UCA 5.2.0 weight keys
			 *  - utf8mb4_0900_ai_ci     is based on UCA 9.0.0 weight keys
			 */
			'400'      => ['4.0.0',   400],
			'520'      => ['5.2.0',   520],
			'0900'     => ['9.0.0',   900],
			'uca1400'  => ['14.0.0', 1400],
	];

	/**
	 * Create a collation analysis. Must be used in a call to fetch_object.
	 */
	public function __construct()
	{
		if (!isset($this->Collation))
			exiterror("SqlMb4Collation not invoked as a class for the fetch_object call!");

		/* our working string - the collation name */
		$this->collate = strtolower($this->Collation);

		/* cast just in case */
		$this->id = (int)$this->Id;

		$this->default_for_charset = ('yes' == strtolower($this->Default));
		
		/* 
		 * Old MySQL (before 8.0.0) & MariaDB (before 12.1) lack the Pad_attribute column, which tells you whether 
		 * a collate lets trailing spaces affect the comparison (and the corresponding column in information_schema.collations).
		 * 
		 * In Very Old MySQL: nonbinary strings are PAD SPACE (ie, ignore trailing whitespace); binary strings are NO PAD.
		 *
		 * In New MySQL: (quote) 
		 *    "Many MySQL collations have a pad attribute of PAD SPACE. 
		 *    The Unicode collations based on UCA 9.0.0 and higher have a pad attribute of NO PAD."
		 *    So, for instance, utf8mb4_bin is PAD_SPACE; utf8mb4_0900_bin is NO PAD.
		 *    MANY collations which lack "nopad" in the name are implicitly NO PAD,
		 *    e.g. utf8mb4_ja_0900_as_cs, but even utf8mb4_0900_bin.
		 *    You are not supposed to be able to tell whether a collate is nopad without access to that new column.
		 *
		 * In MariaDB: collations are PAD SPACE unless they have _nopad_ in their name.
		 *    So utf8mb4_bin is PAD SPACE and utf8mb4_nopad_bin is NO PAD.
		 *    But they introduced many nopad collations while copying the MySQL names.
		 *    They called these "aliases". It's in the COMMENT column of information_schema.collations, e.g.
		 *    utf8mb4_0900_bin has the comment "Alias for utf8mb4_nopad_bin".
		 *    This behaviour DOES NOT seem to apply to uca1400 collates. Those seem to switch to
		 *    "what it says on the tin" for pad/nopad (as part of finally giving all 8 options for as/cs/pad).
		 * 
		 * SO: we have to work as follows.
		 *    First, if the "pad_attribute" column is present, believe it.
		 *    Otherwise, if _nopad_ is in the name, believe it.
		 *    Otherwise, if the Unicode version is set explictly to 9.0.0, assume NO PAD behaviour.
		 *    Otherwise, it's probably a PAD SPACE collation, that is "ignore trailing spaces".
		 *    This procedure should cover all cases until we get to the stage where all DB servers have Pad_attribute. 
		 */
		if (isset($this->Pad_attribute))
			$this->ignore_trailing_space = ('pad space' == strtolower($this->Pad_attribute));
		else if (str_contains($this->collate,  '_nopad_'))
			$this->ignore_trailing_space = false;
		else if (str_contains($this->collate,  '_0900_'))
			$this->ignore_trailing_space = false;
		else
			$this->ignore_trailing_space = true;
		
		/* bit of cleanup, probably not needed */
		unset($this->Pad_attribute, $this->Id, $this->Collation, $this->Default, $this->Compiled, $this->Sortlen, $this->Charset);
		
		/* OK we're done now with the info available through the DB fields. Now parse the COLLATE string. */
		$parse_me = $this->collate;
		/* mysql non-language 0900 collates do not say "unicode"; it's implicit; for ease of parsing, make explicit */
		/* cqpweb-add-on-suite fix: CQPweb wrote "utfmb4" here, which the loop below took for a language, so every
		 * MySQL 0900 collation counted as language-specific */
		$parse_me = preg_replace('/^utf8mb4_0900_/', 'utf8mb4_unicode_0900_', $parse_me);
		/* likewise the UCA 1400 collates in MariaDB do not say "unicode"; let's make it explicit. */
		$parse_me = preg_replace('/^uca1400_/', 'unicode_uca1400_general_', $parse_me);
		/* the other thing fixed above is that names for non-language-specific UCA1400 collates have "general" as implicit.
		   so we make it always present, to be overridden at a later point in parsing by a language, if any. */
		
		foreach (explode('_', $parse_me) as $index => $fragment)
		{
			switch($fragment)
			{
			case 'utf8mb4':
				/* nearly always present, though may be absent for a uca1400 collate; ignore */
			case 'nopad':
				/* already dealt with */
			case 'ks':
				/* we don't care, we shouldn't be using Japanese-lang-specific anyway */
				break;
				
			case 'w2':
				/* this terminal modifier is found on some Thai collations in MariaDB.
				 * treat the same as bin as its presence seems to preclude as, ai and cs, ci;
				 * but DON'T count it as explicit and bin. */
				$this->accent_sensitive = true;
				$this->case_sensitive = true;
				break;
				
			case 'bin':
				/* for our purposes here, bin == as_cs */
				$this->accent_is_explicit = true;
				$this->accent_sensitive = true;
				$this->case_sensitive = true;
				$this->is_bin = true;
				break;
				
			case 'ai':
				$this->accent_is_explicit = true;
				$this->accent_sensitive = false;
				break;
				
			case 'as':
				$this->accent_is_explicit = true;
				$this->accent_sensitive = true;
				break;
				
			case 'ci':
				$this->case_sensitive = false;
				if (!$this->accent_is_explicit)
					$this->accent_sensitive = false; /* ci implies ai if no explicit accent marker... */
				break;
				
			case 'cs':
				/* this one is tricksy, precious */
				if (1 == $index)
				{
					/* cs means 'czech' if it's a language */
					$this->language = 'czech';
					$this->is_general = $this->is_bin = false;
					break;
				}
				$this->case_sensitive = true;
				if (!$this->accent_is_explicit)
					$this->accent_sensitive = true; /* cs implies as if no explicit accent marker... */
				break;
				
			case 'unicode':
				$this->is_unicode = true;
				break;
				
			case 'general':
				$this->is_general = true;
				break;
				
			default:
				if (isset(self::$unicode_version_map[$fragment]))
				{
					/* it's a unicode version. */
					list($this->unicode_version_string, $this->unicode_version_sort) = self::$unicode_version_map[$fragment];
					break;
				}
				if (preg_match('/^mysql\d+$/', $fragment))
				{
					/* it's a compatibility collation marker. */
					$this->is_compatibility = true;
					break;
				}
				
				/* anything else, we assume to be a language */
				$this->language = $fragment;
				$this->is_general = $this->is_bin = false;
				/* because the collation algorithm used is neither UCA, nor "general", nor binary comparison */
				
				break;
			}
		}
		/* after looping all explicit items, discover unicode version, which we assume to be 4.0 if no other evidence is available. */
		if (empty($this->unicode_version_string))
			list($this->unicode_version_string, $this->unicode_version_sort) = self::$unicode_version_map['400'];
	}
	
	/**
	 * Compare two collations, and sort them for "goodness".
	 * Better one first. 
	 * 
	 * @param  SqlMb4Collation $a    First comparandum.
	 * @param  SqlMb4Collation $b    Second comparandum.
	 * @return int                   As required for the array user-sort functions.
	 */
	public static function compare(SqlMb4Collation $a, SqlMb4Collation $b) : int
	{
		/* one that is unicode is better than one that isn't */
		if ($a->is_unicode && !$b->is_unicode)
			return 1;
		if (!$a->is_unicode && $b->is_unicode)
			return -1;
		if (!$a->is_unicode && !$b->is_unicode)
		{
			/* one that is general is better than one that isn't */
			if ($a->is_general && !$b->is_general)
				return 1;
			if (!$a->is_general && $b->is_general)
				return -1;
			/* one that declares no language is better than one that declares one */
			if (empty($a->language) && !empty($b->language))
				return 1;
			if (!empty($a->language) && empty($b->language))
				return -1;
		}
		
		/* we know now that we are dealing with two that both use the UCA. */
		
		/* cqpweb-add-on-suite fix: CQPweb chose MariaDB's Croatian collation for new corpora; one that declares no language is better than one that declares one (language-specific UCA collations,
		 * such as MariaDB's uca1400_croatian_*, keep is_unicode, so the check above does not separate them) */
		if (empty($a->language) && !empty($b->language))
			return 1;
		if (!empty($a->language) && empty($b->language))
			return -1;
		
		/* a more recent Unicode version is better than an older one (or one where the version is implicit, ==> 4.0.0) */
		if ($a->unicode_version_sort > $b->unicode_version_sort)
			return 1;
		if ($a->unicode_version_sort < $b->unicode_version_sort)
			return -1;
		
		/* one which treats trailing spaces like any other char is better than one that ignores them */
		if (!$a->ignore_trailing_space && $b->ignore_trailing_space)
			return 1;
		if ($a->ignore_trailing_space && !$b->ignore_trailing_space)
			return -1;
		
		/* one with explicitly declared accent is better than one where it's implicit */
		if ($a->accent_is_explicit && !$b->accent_is_explicit)
			return 1;
		if (!$a->accent_is_explicit && $b->accent_is_explicit)
			return -1;
		
		/* one with [as] declared by [as] is better than one with [as] declared by bin */
		if (!$a->is_bin && $b->is_bin)
			return 1;
		if ($a->is_bin && !$b->is_bin)
			return -1;
		
		/* compatibility is worse than non-compatibility */
		if (!$a->is_compatibility && $b->is_compatibility)
			return 1;
		if ($a->is_compatibility  && !$b->is_compatibility)
			return -1;
		
		/* no difference identified */
		return 0;
	}
}

