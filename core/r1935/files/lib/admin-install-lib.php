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

/** @var array $METADATA_TYPE_IS_ENABLED (suppress Eclipse issue with const arrays) */

/**
 * @file
 * 
 * This file contains functions used in the installation of CQPweb system corpora
 * (not including text metadata installation!)
 * 
 * It should generally not be included into scripts unless the user is a sysadmin.
 */




/**
 * Just a little object to hold info on the install corpus parsed from GET;
 * NOT an independent module in any way, shape or form, just a way to simplify
 * variable parsing.
 * 
 * It is used in only one place - the function install_new_corpus.
 * 
 * @see install_new_corpus()
 */
class InstallNewCorpusInfo
{
	private $is_user_corpus = false;
	
	public $corpus_name;
	
	public $send_sysadmin_email_when_done;
	
	private $language;
	
	
	public $already_cwb_indexed;
	
	public $main_script_is_r2l;
	
	public $omit_unknown_s_attributes;
	
	/** ORDERED array of statements to create/adjust the corpus_info entry. */
	public $corpus_info_sql_insert;
	
	public $title;
	
	private $colour_scheme;
	
	/** the actual set of p-attribute handles */
	public $p_attribute_handles = [];
	/** the actual set of s-attribute handles */
	public $s_attribute_handles = [];


	/** p-attribute string bits for the cwb-encode command line */
	public $p_attributes = [];
	/** array of statements to create p-attribute entries in the DB */
	public $p_attributes_sql_insert = [];
	/** handle of the primary annotation */
	public $primary_p_attribute = null;
	/** s-attribute string bits for the cwb-encode command line */
	public $s_attributes = [];
	/** array of statements to create s-attribute entries in the DB */
	public $s_attributes_sql_insert = [];

	/** list of data files for input */
	public $file_list;


	/* constructor is sole public function */
	public function __construct()
	{
		/* an aforethought: communications to sysadmin */
		if (isset($_GET['emailDone']))
			$this->send_sysadmin_email_when_done = (bool)$_GET['emailDone'];
		else
			$this->send_sysadmin_email_when_done = false;
		
		
		/* first thing: establish which mode we are dealing with 
		 *              ======================================== */
		$this->already_cwb_indexed = ($_GET['admF'] === 'installCorpusIndexed'); 
		
		
		/* get each thing from GET *
		 * ======================= */
		
		/* the corpus name: first, the handle */
		if (empty($_GET['corpus_name']))
			exiterror("No corpus handle was supplied.");
		
		$this->corpus_name = strtolower($_GET['corpus_name']);
		
		$why = 0;
		if (!handle_check_for_registry($this->corpus_name, HANDLE_MAX_CORPUS, $why))
		{
			if ($why == HANDLE_BAD_TOOLONG)
				exiterror("That corpus name is invalid because it is too long (the maximum length is " . HANDLE_MAX_CORPUS . " characters.)");
			if ($why == HANDLE_BAD_BADCHAR)
				exiterror("That corpus name is invalid. You must specify a corpus name using only ASCII letters, underscores, or (except as first character) digits.");
		}
		if (substr($this->corpus_name, -6) == '__freq')
			exiterror("That corpus name is invalid because it ends in __freq (not allowed!)");
		
		/* check whether corpus already exists */
		if (corpus_exists_by_handle($this->corpus_name))
			exiterror("Corpus `$this->corpus_name' already exists on the system. Please specify a different name for your new corpus.");
		
		/* check handle against reserved words */
		if (in_array($this->corpus_name, CQPWEB_RESERVED_SUBDIRS))
			exiterror("The following corpus names are not allowed: " . implode(' ', CQPWEB_RESERVED_SUBDIRS));
		
		
		/* we may also have a language label. */
		if ( ! preg_match('/^[a-z]{3}$/', $this->language = $_GET['language'] ?? 'und') )
			$this->language = 'und';
		
		
		
		/* ***************** */
		
		if ($this->already_cwb_indexed)
			$this->parse_info_on_indexed_corpus();
		else
		{
			/* the corpus is NOT already indexed, so get the information we need to set it up from GET. */
			
			/* FIRST, the file list. */

			$array_of_files = array_keys(preg_grep('/^iF_\d+$/', array_flip($_GET)));
			
			$this->file_list = convert_uploaded_files_to_realpaths($array_of_files);
			
			if (empty($this->file_list))
				exiterror("You must specify at least one file to include in the corpus!");
			
			/* THEN, the attribute setup. */
			$this->load_p_atts_based_on_get();
			$this->load_s_atts_based_on_get();
		}
		
		
		
		/* ***************** */
		
		/* quick sanity check that no attributes have the same name */
		$overlap = array_intersect($this->p_attribute_handles, $this->s_attribute_handles);
		if (!empty($overlap))
			exiterror("You cannot use the name '{$overlap[0]}' for both an annotation and an XML element type!");
		
		
		
		/* ******************* */
		
		/* everything else! */
		
		$this->load_corpus_info_based_on_get();
		
		/* note, this has to be the last action in the constructor, so that all the
		 * statements are appended AFTER creation of the entry in the corpus_info table. */
		
	}
	/* end constructor */
	
	
	
	/**
	 * Get blocks of information from the registry file & from cwb-describe-corpus, for use below.
	 * Involves checking validity of the registry path & the data directory.
	 */
	private function parse_info_on_indexed_corpus() : void
	{
		$m = null;
		
		/* are we using templates to fill in missing info? */
		$x_template = get_xml_template_info(        (int)($_GET['infoXmlTemplate']        ?? -1) ); 
		$a_template = get_annotation_template_info( (int)($_GET['infoAnnotationTemplate'] ?? -1) ); 
		// TODO template use not tested yet.
		
		$use_normal_regdir = (bool)$_GET['corpus_useDefaultRegistry'];
		$registry_file = standard_corpus_reg_path($this->corpus_name);
		
		if (!$use_normal_regdir)
		{
			$orig_registry_file = 
				'/' 
				. trim(trim($_GET['corpus_cwb_registry_folder']), '/')
				. '/' 
				. $this->corpus_name
				;
			if (is_file($registry_file))
				exiterror("A corpus by that name already exists in the CQPweb registry!");
			if (!is_file($orig_registry_file))
				exiterror("The specified CWB registry file does not seem to exist in that location.");
			/* the next check is probably a bit paranoid, but just in case ... */
			if (!is_readable($orig_registry_file))
				exiterror("The specified CWB registry file cannot be read (suggestion: check file ownership/permissions).");
			
			/* we have established that the desired registry file does not exist and the original we are importing from does,
			 * so we can now import the registry file into CQPweb's registry */
			copy($orig_registry_file, $registry_file);
		}
		else
		{
			/* check that the registry file exists */
			if (!is_file($registry_file))
				exiterror("The specified CWB corpus does not seem to exist in CQPweb's registry.");
		}
		
		/* we are assured of the existence of a suitable reg file within our normal registry. So read it into a var for parsing. */
		$regdata = file_get_contents($registry_file);
		
		/* since it exists in our normal registry, we can also use cwb-describe-corpus on it there. */
		$descdata = get_cwb_describe_corpus(strtoupper($this->corpus_name));
		
		
		
		/* now we have the data blocks, use them for some additional checks before extracting attributes. */
		
		/* check that the corpus data directory actually exists. */
		if (1 > preg_match("/\bHOME\s+(.*?)\n/", $regdata, $m) )
		{
			if (!$use_normal_regdir)
				unlink($registry_file);
			exiterror("A data-directory path could not be found in the registry file for the CWB corpus you specified."
				. "\n\nEither the data-directory is unspecified, or it is specified with a relative path (an absolute path is needed).");
		}
		$test_datadir = trim($m[1]);
		//TODO does not account for possibility of a quoted string as the path.
		
		if (!is_dir($test_datadir))
			exiterror("The data directory specified in the registry file [$test_datadir] could not be found.");
		
		/* check that <text> and <text_id> are s-attributes */
		if (preg_match('/\bSTRUCTURE\s+text\b/', $regdata) < 1  || preg_match('/\bSTRUCTURE\s+text_id\b/', $regdata) < 1)
			exiterror("Pre-indexed corpora require s-attributes text and text_id!!");
		
		
		
		
		/* ******************* */
		
		/* p-attributes */
		
		preg_match_all("/ATTRIBUTE\s+(\w+)\s*[#\n]/", $regdata, $m, PREG_PATTERN_ORDER);
		
		$reg_order = 1; /* order in the reg file will be used instead of template order */
		
		foreach($m[1] as $p)
		{
			if ($p == 'word')
				continue;
			
			/* look up mising information rfrom the template, if we can */
			$ix = -1;
			if (isset($a_template))
			{
				foreach($a_template->attributes as $k => $att_info)
				{
					if ($p == $att_info->handle)
					{
						$ix = $k;
						break;
					}
				}
			}
			
			$this->p_attributes[$reg_order] = $p;
			
			if (0 > $ix)
				/* template entry not found */
				$this->p_attributes_sql_insert[] = sql_for_p_att_insert($this->corpus_name, $p, '', '', '', $reg_order, true, true, true, false);
			else
				/* template entry found */
				$this->p_attributes_sql_insert[] = sql_for_p_att_insert(
				                                                        $this->corpus_name, 
				                                                        $p, 
				                                                        $a_template->attributes[$ix]->description ?? '', 
				                                                        $a_template->attributes[$ix]->tagset ?? '', 
				                                                        $a_template->attributes[$ix]->url ?? '', 
				                                                        $reg_order, 
				                                                        $a_template->attributes[$ix]->ft_required ?? true, 
				                                                        $a_template->attributes[$ix]->accent_sensitive ?? true, 
				                                                        $a_template->attributes[$ix]->case_sensitive ?? true, 
				                                                        $a_template->attributes[$ix]->is_feature_set ?? false
				                                                       );
			$reg_order++;
		}
		$this->p_attribute_handles = $this->p_attributes;
		
		
		/* ******************* */
		
		/* s-attributes */
		
		$this->s_attribute_handles = array();
		
		preg_match_all("/s-(?:att|ATT)\s+(\S+)\s+\d+ regions\s*(\(with annotations\))?\s*/", $descdata, $m, PREG_SET_ORDER);
		
		/* first pass fills the list of handles, so that on the next pass, we can check for family-heads. */
		foreach($m as $structure)
			$this->s_attribute_handles[] = $structure[1];
		
		/* second pass works out the SQL for each s-attribute from the registry file, assuming all are free-text. */
		foreach($m as $structure)
		{
			/* HANDLE */
			$s = $structure[1];
			
			/* look up missing information from the template, if we can */
			$ix = -1;
			if (isset($x_template))
			{
				foreach($x_template->attributes as $k => $att_info)
				{
					if ($s == $att_info->handle)
					{
						$ix = $k;
						break;
					}
				}
			}
			
			/* DATATYPE: none for -S, for -V it is freetext (admin user can change later), unless it's text_id, in which case unique id */
			if (empty($structure[2]))
				$dt = METADATA_TYPE_NONE;
			else
				$dt = ($s == 'text_id' ? METADATA_TYPE_UNIQUE_ID : METADATA_TYPE_FREETEXT);
			/* template lookup */
			if (0 <= $ix)
				$dt = $x_template->attributes[$ix]->datatype;
			
			/* FAMILY */
			$att_family = $s;
			if (false !== strpos($s, '_'))
			{
				list($poss_fam) = explode('_', $s);
				if (in_array($poss_fam, $this->s_attribute_handles))
					$att_family = $poss_fam;
			}
			
			/* DESCRIPTION */
			$desc = "Structure ``$s''''";
			/* template lookup */
			if (0 <= $ix)
				$desc = $x_template->attributes[$ix]->description;
			
			
			/* note: we do not actually need the s_attributes array in this case, as it is only used for the cwb-encode command line;
			 * but we DO need to build a list of insert statements for the XML metadata table. */
			$this->s_attributes_sql_insert[] = sql_for_s_att_insert($this->corpus_name, $s, $att_family, $desc, $dt);
		}
		
		/* ******************* */
		
		/* and round off with corpus_info. */
		
		/* note that no "primary" annotation is created if we are loading in an existing corpus;
		 * instead, the primary annotation can be set later.
		 * note also that cwb_external applies EVEN IF the indexed corpus was already in this directory
		 * (its sole use is to prevent deletion of data that CQPweb did not create)
		 * 
		 * The inital "current corpus collation" is set based on the defaults for accent-sensitive, case-sensitve;
		 * both these are false by default. 
		 */
		$word_collate = get_best_sql_collation(false, false);
		$this->corpus_info_sql_insert[] =
			"insert into corpus_info
				(corpus,                 primary_annotation, cwb_external, word_collate)
			values
				('{$this->corpus_name}', NULL,               1,            '$word_collate')";
	}
	
	
	private function load_corpus_info_based_on_get() : void
	{
		/* this method should not run until the initial statement in the array has been created (the "insert" statement) */
		if (1 != count($this->corpus_info_sql_insert))
			exiterror("Critical code error: can't create corpus_info updates as there is no INSERT statement!");
		
		/* FIRST: prepare remaining corpus-level info from get */
		
		$this->title               = escape_sql($_GET['corpus_description']);
		$this->main_script_is_r2l  = ( (isset($_GET['corpus_scriptIsR2L'])    && $_GET['corpus_scriptIsR2L']    === '1') ? '1'      : '0');
		
		$this->encode_charset = ( isset($_GET['corpus_charset']) ? CQP::translate_corpus_charset_to_cwb($_GET['corpus_charset']) : 'utf8' );
		if(is_null($this->encode_charset))
			$this->encode_charset  = 'utf8';
		/* note that the charset is ONLY used for cwb-encode, not for the corpus_info statements;
		 * that means this var is never used when an existing corpus is added to CQPweb,
		 * so it is safe to let it default to utf-8. */
		
		/* colour scheme : defaults blue */
		$scheme = trim($_GET['colourScheme'] ?? 'blue', '~');
		if (!in_array($scheme, array_keys(list_css_colour_schemes())))
			$this->colour_scheme = '~blue';
		else
			$this->colour_scheme = '~' . $scheme;
		
		/* OK, now we can assemble the SQL update. */
		$this->corpus_info_sql_insert[] 
			= "update corpus_info 
					set
						cqp_name = '" . strtoupper($this->corpus_name) . "',
						main_script_is_r2l = {$this->main_script_is_r2l},
						title = '{$this->title}',
						colour_scheme = '{$this->colour_scheme}',
						language = '{$this->language}'
					where corpus = '{$this->corpus_name}'";
	}


	private function load_s_atts_based_on_get() : void
	{
		/* what should be done with unknown <xml_elements> ? */
		$this->omit_unknown_s_attributes = 'omit' == ($_GET['unknownXml'] ?? 'omit');

		if (!isset($_GET['useXmlTemplate']))
			exiterror("Critical error: missing parameter useXmlTemplate");

		if ('~~probeSs' == $_GET['useXmlTemplate'])
		{
			/* probe corpus text for whatever XML is present and index all of it */
			$probe_results = probe_xml_structure($this->file_list);
			/* note that the caller function set up $this->file_list before this child func got called */

			/* this is a simplification of the code for custom s-attribute setup below. */
			foreach($probe_results as $handle => $atts)
			{
				assert_good_s_attribute_handle($handle);
				$this->s_attributes_sql_insert[] = sql_for_s_att_insert($this->corpus_name, $handle, $handle, "", METADATA_TYPE_NONE);
				$encode_str = $handle;
				$this->s_attribute_handles[] = $handle;
				foreach ($atts as $att_handle)
				{
					$this->s_attribute_handles[] = $auto_name = $handle.'_'.$att_handle;
					assert_good_s_attribute_handle($auto_name);
					$encode_str .= '+' . $att_handle;
					$dt = ('text_id' == $auto_name ? METADATA_TYPE_UNIQUE_ID : METADATA_TYPE_FREETEXT);
					$this->s_attributes_sql_insert[] = sql_for_s_att_insert($this->corpus_name, $auto_name, $handle, '', $dt);
				}
				$this->s_attributes[] = $encode_str;
			}
		}
		else if ('~~customSs' == $_GET['useXmlTemplate'])
		{
			/* custom s-attributes */

			/* note this code draws on what is done in template setup, EXCEPT instead of building variables to
			 * create a template in the DB, we build variables for corpus indexing. */
			
			for ( $i = 1, $a_ix = 0; !empty($_GET["customSHandle$i"]) ; $i++, $a_ix++ )
			{
				$handle = $_GET["customSHandle$i"];
				assert_good_s_attribute_handle($handle);
				
				$description = $_GET["customSDesc$i"];
				if (255 < strlen($description))
					exiterror("Overlong s-attribute description ``{$description}'' (must be 255 characters (bytes) or less).");
				
				$this->s_attributes_sql_insert[] = sql_for_s_att_insert($this->corpus_name, $handle, $handle, escape_sql($description), METADATA_TYPE_NONE);
				
				$encode_str = $handle;
				$this->s_attribute_handles[] = $handle;
				
				/* attributes of the element */
				for ( $j = 1; !empty($_GET["customSHandleAtt{$i}_$j"]) ; $j++)
				{
					/* grab and check handle and desc */
					$att_handle = $_GET["customSHandleAtt{$i}_$j"];
					
					/* will the handle and family result in a valid s-attribute name? */
					$this->s_attribute_handles[] = $auto_name = $handle.'_'.$att_handle;
					assert_good_s_attribute_handle($auto_name);
					
					$att_desc = $_GET["customSDescAtt{$i}_$j"];
					if (255 < strlen($att_desc))
						exiterror("Overlong s-attribute description ``{$att_desc}'' (must be 255 characters (bytes) or less).");
					
					/* check the datatype: what is allowed here must track what is allowed in an XML template */
					$dt = (int)$_GET["customSTypeAtt{$i}_$j"];

					if (!METADATA_TYPE_IS_ENABLED[$dt])
						exiterror("Invalid attribute datatype supplied for attribute ``{$att_handle}''!");
					
					/* ok, we can now add the bits n pieces... */
					$encode_str .= '+' . $att_handle;
					$this->s_attributes_sql_insert[] = sql_for_s_att_insert($this->corpus_name, $auto_name, $handle, escape_sql($att_desc), $dt);
				}
				
				/* we now have the complete string for cwb-encode so add to array.... */
				$this->s_attributes[] = $encode_str;
			}
		}
		else
		{
			/* s-attributes from XML template */
			
			$template_id = (int)$_GET['useXmlTemplate'];
			
			if (!set_install_data_from_xml_template($template_id, $this->corpus_name, $this->s_attributes, $this->s_attributes_sql_insert))
				exiterror("Critical error: nonexistent XML template specified.");
			
			foreach (get_xml_template_info($template_id)->attributes as $a)
				$this->s_attribute_handles[] = $a->handle;
		}
	
	}
	
	
	
	private function load_p_atts_based_on_get() : void
	{
		if (!isset($_GET['useAnnotationTemplate']))
			exiterror("Critical error: missing parameter useAnnotationTemplate");
		
		if ('~~customPs' == $_GET['useAnnotationTemplate'])
		{
			/* custom p-attributes */
			
			for ( $q = 1 ; !empty($_GET["customPHandle$q"]) ; $q++ )
			{
				$cand = $_GET["customPHandle$q"];
				assert_good_p_attribute_handle($cand);
				
				switch($_GET["customP_clt$q"] ?? 'ascs')
				{
				case 'aici':   $as = false;   $cs = false;   break;
				case 'aics':   $as = false;   $cs = true;    break;
				case 'asci':   $as = true;    $cs = false;   break;
				default:  /* treat "anything else" as ascs. */
				case 'ascs':   $as = true;    $cs = true;    break;
				}
				
				$ftr = (bool)($_GET["customP_ftr$q"] ?? true);
				$ifs = (bool)($_GET["customP_ifs$q"] ?? false);
				
				$this->p_attributes[] = ( $ifs ? "$cand/" : $cand );
				
				$this->p_attribute_handles[] = $cand;
				
				$this->p_attributes_sql_insert[] 
					= sql_for_p_att_insert(
							$this->corpus_name, 
							$cand, 
							($_GET["customPDesc$q"]   ?? $cand), 
							($_GET["customPTagset$q"] ?? ''), 
							($_GET["customPurl$q"]    ?? ''),
							$q,
							$ftr, $as, $cs, $ifs 
						);
				
				if (isset($_GET['customPPrimary']) && (int)$_GET['customPPrimary'] == $q)
					$this->primary_p_attribute = $cand;
			}
		}
		else
		{
			/* p-attributes from annotation template */
			
			$template_id = (int)$_GET['useAnnotationTemplate'];
			$this->primary_p_attribute = ''; /* so that it can accept a string as out-argument */
			
			if (!set_install_data_from_annotation_template($template_id, $this->corpus_name, $this->primary_p_attribute, $this->p_attributes, $this->p_attributes_sql_insert))
				exiterror("Critical error: nonexistent annotation template specified.");
			
			foreach($this->p_attributes as $pp)
				$this->p_attribute_handles[] = trim($pp, "/");
		}
		
		if (!empty($this->primary_p_attribute))
			$prim_val = " '" . $this->primary_p_attribute ."' ";
		else
			$prim_val = " NULL ";
		
		/* cqpweb-add-on-suite fix: CQPweb installed a new corpus with no collation; the initial collation follows the defaults for accent-sensitive and case-sensitive, both false, as for a corpus loaded from existing CWB data */
		$word_collate = get_best_sql_collation(false, false);
		$this->corpus_info_sql_insert[] = "insert into corpus_info (corpus, primary_annotation, word_collate) values ('{$this->corpus_name}', $prim_val, '$word_collate')";
	
	} 
	/* end method load_p_atts_based_on_get() */


}
/* end class InstallNewCorpusInfo */




function install_new_corpus()
{
	global $Config;
	
	/* note that most of the overall setup time is taken up by other processes (cwb-encode etc.), so this is only rarely needed. */
	php_execute_time_unlimit();
	
	$info = new InstallNewCorpusInfo;
	/* we need both case versions here */
	$corpus = $info->corpus_name;
	$CORPUS = strtoupper($corpus);
	
	
	/* =============================================================================== *
	 * create web symlink FIRST, so that if indexing fails, deletion should still work *
	 * =============================================================================== */
	
	$newdir = '../' . $corpus;
	
	if (file_exists($newdir))
	{
		if (!is_link($newdir))
			recursive_delete_directory($newdir);
		else
			unlink($newdir);
	}
	
	if (!symlink("exe", $newdir))
		exiterror("A web-folder for the new corpus could not be created at location '$newdir' . " 
			. "Please make sure your web server has permission to write files to the directory where the CQPweb scripts are installed.");
	chmod($newdir, 0775);
	
	
	/* sql table inserts */
	do_sql_transaction(array_merge($info->corpus_info_sql_insert, $info->p_attributes_sql_insert, $info->s_attributes_sql_insert));
	$corpus_id = corpus_name_to_id($corpus);
	
	
	/* ========================================================================== *
	 * CWB setup comes after the SQL ops; if it fails, deletion should still work *
	 * ========================================================================== */
	
	if ($info->already_cwb_indexed)
		;
	else
	{
		/* cwb-create the file */
		$datadir = standard_corpus_index_path($corpus);
		
// test code for a bug:
//if (realpath($datadir) == realpath($Config->dir->index)) {exit("Critical error in installation: corpus dir not specified");}
// NB. This bug appears, in 3.2, to have been triggered by corpus handles that were over the length limit.
// However, the responsible function (cqpweb_handle_enforce) was scrubbed in the 3.3 upgrade. So this bug is, in principle, fixed.

		if (is_dir($datadir))
		{
			if (!is_link($datadir))
				recursive_delete_directory($datadir);
			else
				unlink($datadir);
		}
		mkdir($datadir, 0775);

		$regfile = standard_corpus_reg_path($corpus);

		/* run the commands one by one */
		$encode_comm_errs = [];
		$encode_command = cwb_encode_new_corpus_command(
								$corpus, $info->encode_charset, $datadir, 
								$info->file_list, $info->p_attributes, $info->s_attributes, 
								$info->omit_unknown_s_attributes,
								$encode_comm_errs
								);
		if (!$encode_command)
			exiterror($encode_comm_errs);
		
		$exit_status_from_cwb = 0;
		/* NB this array collects both the commands used and the output sent back (via stderr, stdout) */
		$output_lines_from_cwb = array($encode_command);
		
		exec($encode_command, $output_lines_from_cwb, $exit_status_from_cwb);
		if (0 != $exit_status_from_cwb)
			exiterror(array_merge(array("cwb-encode reported an error! Corpus indexing aborted."), $output_lines_from_cwb)); 
		
		/* registry will have been created by the previous step */
		chmod($regfile, 0664);
		
		$output_lines_from_cwb[] = $makeall_command = "{$Config->path_to_cwb}cwb-makeall -r \"{$Config->dir->registry}\" -V $CORPUS 2>&1";
		
		exec($makeall_command, $output_lines_from_cwb, $exit_status_from_cwb);
		if (0 != $exit_status_from_cwb)
			exiterror(array_merge(array("cwb-makeall reported an error! Corpus indexing aborted."), $output_lines_from_cwb));
		
		if (! cwb_compress_corpus_index($CORPUS, $output_lines_from_cwb))
			exiterror($output_lines_from_cwb);
		
		
		/*
		 * Finally, we save the entire output blob to preserve its contents.
		 * The "finished" screen has a link which slide-downs the content of this field 
		 * to display the output from CWB. This allows you to see, f'rinstance, any dodgy messages 
		 * about XML elements that were droppped or encoded as literals.
		 */
		update_corpus_indexing_notes($corpus_id, $output_lines_from_cwb);
	
	}
	/* end else (from if cwb index already exists) */
	
	/* now the CWB index has been created, we can log its disk space usage in the database */
	update_corpus_index_size($corpus_id);
	
	
	
	/* ================================================= *
	 * post-installation datatype checks on S-attributes *
	 * ================================================= */

	/* We cannot check s-attribute validity before the S-attributes actually exist. 
	 * Now, we should check each one - and if validity check fails, switch the datatype 
	 * to the most permissive (i.e. FREETEXT). And we log that in the indexing notes.
	 */
	check_corpus_xml_datatypes($corpus_id);


	/* send sysadmin notification via email, if we've been asked to do so */
	if ($info->send_sysadmin_email_when_done)
		send_cqpweb_email(
			$Config->server_admin_email_address, 
			"CQPweb says: indexing complete ($corpus)", 
			"\n\nYour CQPweb corpus ($corpus) had completed first-stage installation\nas of " 
				.  @date(CQPWEB_UI_DATE_FORMAT) 
				. " .\n\nbest wishes,\n\nThe CQPweb server.\n\n"
			);

	/* make sure execute.php takes us to a nice results screen */
	$_GET['locTo'] = "index.php?ui=installCorpusDone&newlyInstalledCorpus={$info->corpus_name}";

}
/* end of function "install_new_corpus" */


/**
 * Probe one or more VRT file paths to deduce the XML structure.
 * Paths should be absolute. Return array: element strings pointing to arrays of attributes.
 */
function probe_xml_structure(array $file_paths) : array
{
	$mm = $m = null;
	
	$found = [];

	foreach($file_paths as $path)
	{
		$src = PossiblyCompressedFileReader::open($path);

		while ($line = $src->read())
		{
			/* if files have been chained together, an XML line might have acquired a stray zero-width no-break space! */
			$line = preg_replace("/^\x{feff}/u", '', $line);

			if (!preg_match('~^<[^/!?]~u', $line))
				continue;

			$atts = [];

			if (preg_match('/^<(\S+)\s+(\S.*?)>/', $line, $m))
			{
				/* we have attributes */
				$el = $m[1];
				if (preg_match_all('/\b(\S+?)\s*=\s*(["\'])(.*?)(\2)/', $m[2], $mm))
					$atts = array_unique($mm[1]);
			}
			else
			{
				/* no attributes */
				$el = preg_replace('/[\s<>]/', '', $line);
				$atts = [];
			}

			if (isset($found[$el]))
				$found[$el] = array_unique(array_merge($found[$el], $atts));
			else
				$found[$el] = $atts;
		}
	}

	return $found;
}
