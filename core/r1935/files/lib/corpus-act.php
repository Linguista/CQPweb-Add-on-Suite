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
 * This file contains the script for actions affecting corpus settings etc.
 * 
 * Currently, mnay of these things are done using execute.php.
 * 
 * However, once people can index their own corpora, this will not be an option:
 * we do not allow non-admin users to use that script!
 */

/* Allow for usr/x/xxxx/corpus: if we are 4 levels down instead of 2, move up 3 levels in the directory tree */
if (! is_dir('../lib'))
	chdir('../../../../exe');

require('../lib/environment.php');


/* include all function files */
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
require('../lib/template-lib.php');
require('../lib/xml-lib.php');


/* declare global variables */
$Corpus = $User = $Config = $m = null;

/* check: if this is a system corpus, only let the admin use.  If it's a user corpus, let the owner use. */
cqpweb_startup_environment( CQPWEB_STARTUP_CHECK_OWNER_OR_ADMIN , RUN_LOCATION_CORPUS );



/* set a default "next" location..." */
$next_location = "index.php?ui=corpusSettings";
/* cases are allowed to change this */

$script_action = isset($_GET['caAction']) ? $_GET['caAction'] : false; 


switch ($script_action)
{
	/*
	 * =======================
	 * CORPUS SETTINGS ACTIONS
	 * =======================
	 */
	
case 'updateCorpusTitle':
	
	if (!isset($_GET['newTitle']))
		exiterror("Missing parameter for new corpus title.");
	
	update_corpus_title($Corpus->id, $_GET['newTitle']);
	
	break;
	
	
case 'updateCorpusLang':
	
	if (!isset($_GET['newLang']))
		exiterror("Missing parameter for new corpus language.");
	
	require("../lib/iso639-lib.php");
	
	if (isset(Iso639::MAP_TO_NAME[$_GET['newLang']]))
		update_corpus_language($Corpus->id, $_GET['newLang']);
	else
		exiterror("Invalid ISO 639 language code ({$_GET['newLang']})");
	
	break;
	
	
case 'updatePrimaryClassification':
	
	if (!isset($_GET['newField']))
		exiterror("Missing parameter for new primary classification.");
	
	update_corpus_primary_classification_field($Corpus->id, $_GET['newField']);
	
	break;
	
	
case 'updateExternalUrl':
	
	if (!isset($_GET['newExternalUrl']))
		exiterror("Missing parameter for new external URL.");
	
	update_corpus_external_url($Corpus->id, $_GET['newExternalUrl']);
	
	break;
	
	
case 'updateColourScheme':
	
	$scheme = trim($_GET['colourScheme'] ?? 'blue', '~');
	if (!in_array($scheme, array_keys(list_css_colour_schemes())))
		$scheme = '~blue';
	else
		$scheme = '~' . $scheme;
	
	update_corpus_colour_scheme($Corpus->id, $scheme);
	
	break;
	
	
case 'updateAltViewAtt':
	
	if (!isset($_GET['newAltAtt']))
		exiterror("Missing parameter for new alternative-view annotation.");
	
	update_corpus_alt_context_word_att($Corpus->id, $_GET['newAltAtt']);
	
	break;
	
case 'updateAltViewHideEmpty':
	
	if (!isset($_GET['newAltHideEmpty']))
		exiterror("Missing parameter for alternative-view hide-empty setting.");
	
	update_corpus_alt_context_hide_empty($Corpus->id, (bool)$_GET['newAltHideEmpty']);
	
	break;
	
	
case 'updateAccessStatement':
	
	if (!isset($_GET['statement']))
		exiterror("Missing parameter for updated access statement.");
	
	update_corpus_access_statement($Corpus->id, $_GET['statement']);
	
	$next_location = "index.php?ui=manageAccess";
	
	break;
	
	
case 'updateWordCollate':
	
	if (!isset($_GET['newCollate']))
		exiterror("Missing parameter for new case-sensitivity setting.");
	
	$changed_ft = false;
	
	if (preg_match('/^a[is]/', $_GET['newCollate']))
	{
		$newval = 's' == $_GET['newCollate'][1];
		if ($newval != $Corpus->accent_sensitive)
		{
			$changed_ft = true;
			update_corpus_accent_sensitive($Corpus->id, $newval);
		}
	}
	if (preg_match('/c[is]$/', $_GET['newCollate']))
	{
		$newval = 's' == $_GET['newCollate'][3];
		if ($newval != $Corpus->case_sensitive)
		{
			$changed_ft = true;
			update_corpus_case_sensitive($Corpus->id, $newval);
		}
	}
	/* cqpweb-add-on-suite fix: a corpus installed while CQPweb did not store the collation has none: saving the setting stores it */
	if (empty($Corpus->word_collate))
	{
		$changed_ft = true;
		update_corpus_word_collate($Corpus->id);
	}
	
	flush_corpus_info_caches();

	if ( $changed_ft && ($_GET['updateFT'] ?? false) )
	{
		uncache_freqtables_by_corpus($Corpus->id);
		make_freqtables_for_corpus($Corpus->handle, ['word']);
		update_corpus_sttr($Corpus->id);
	}
	else
		$next_location = 'index.php?ui=manageFreqLists';
	
	break;
	
	
case 'updateScriptR2L':
	
	if (!isset($_GET['isR2L']))
		exiterror("Missing parameter for new script right-to-left setting.");

	update_corpus_main_script_is_r2l($Corpus->id, $_GET['isR2L']);

	break;
	
	
case 'updateVisibility':
	
	/* don't let users make their user-corpora visible */
	if (!$User->is_admin())
		break;
	
	if (!isset($_GET['newVisibility']))
		exiterror("Missing parameter for new Visibility setting.");
	
	update_corpus_visible($Corpus->id, $_GET['newVisibility']);
	
	break;
	
	
case 'updateConcScope':
	
	if (isset($_GET['newConcScope']))
	{
		if ('*words*' == $_GET['newConcScopeUnit'] ?? 'nomatch')
			$_GET['newConcScopeUnit'] = '';
		update_corpus_conc_scope($Corpus->id, $_GET['newConcScope'], $_GET['newConcScopeUnit']);
	}
	else
		exiterror("Missing parameter for concordance context-scope update.");

	break;

case 'updateInitExtContext':
	
	if (!isset($_GET['newInitExtContext']))
		exiterror("Missing parameter for new initial extended-context setting.");
	
	update_corpus_initial_extended_context($Corpus->id, $_GET['newInitExtContext']);
	
	break;
	
	
case 'updateMaxExtContext':
	
	if (!isset($_GET['newMaxExtContext']))
		exiterror("Missing parameter for new maximum extended-context setting.");

	update_corpus_max_extended_context($Corpus->id, $_GET['newMaxExtContext']);
	
	break;
	
	
	
	/*
	 * ==================
	 * ANNOTATION ACTIONS
	 * ==================
	 */
	
case 'updateAnnotationInfo':
	
	/* we have incoming annotation metadata to update */
	if (! isset($_GET['annotationHandle']))
		exiterror("Cannot update annotation info: no handle specified.");
	
	if (!($a_info = get_annotation_info($Corpus->id, $_GET['annotationHandle'])))
		exiterror("Cannot update '{$_GET['annotationHandle']}' - not a real annotation!");
	
	update_main_annotation_info($Corpus->id, 
								$_GET['annotationHandle'], 
								$_GET['annotationDescription'] ?? null, 
								$_GET['annotationTagset']      ?? null, 
								$_GET['annotationURL']         ?? null
								);
	$changed_ft = false;
	
	if (isset($_GET['annotationHasFT']) && $a_info->ft_required != (bool)$_GET['annotationHasFT'])
	{
		update_annotation_ft_required($Corpus->id, $_GET['annotationHandle'], (bool)$_GET['annotationHasFT'] );
		drop_unneeded_corpus_freqtable_components($Corpus->id);
		$changed_ft = true;
	}
	
	
	if (isset($_GET['annotationCollate']))
	{
		if (preg_match('/^a[is]/', $_GET['annotationCollate']) && ('s' == $_GET['annotationCollate'][1]) != $a_info->accent_sensitive)
		{
			update_annotation_accent_sensitive($Corpus->id, $_GET['annotationHandle'], 's' == $_GET['annotationCollate'][1] );
			$changed_ft = true;
		}
		if (preg_match('/c[is]$/', $_GET['annotationCollate']) && ('s' == $_GET['annotationCollate'][3]) != $a_info->case_sensitive)
		{
			update_annotation_case_sensitive($Corpus->id, $_GET['annotationHandle'], 's' == $_GET['annotationCollate'][3] );
			$changed_ft = true;
		}
	}
	
	/* if the annotation has changed, update freq tables if requested to do so. */
	if ( $changed_ft && ($_GET['updateFT'] ?? false) )
	{
		/*  get rid of all Scope freqtables */
		uncache_freqtables_by_corpus($Corpus->id);
		
		/* does the cwb freq cache need to change? */
		destroy_outdated_cwb_freqcache($Corpus->handle);
		if (!check_corpus_has_cwb_freqcache_data($Corpus->handle))
			make_cwb_freqcache($Corpus->handle);
		
		make_freqtables_for_corpus($Corpus->handle, [$a_info->handle]);
	}

	$next_location = "index.php?ui=manageAnnotation";
	
	break;
	
	
case 'updateCeqlBinding':
	
	/* we have incoming values from the CEQL table to update */
	$changes = array();
	if (isset($_GET['setPrimaryAnnotation']))
		$changes['primary_annotation']   = ($_GET['setPrimaryAnnotation']   == '~~UNSET' ? null : $_GET['setPrimaryAnnotation']);
	if (isset($_GET['setSecondaryAnnotation']))
		$changes['secondary_annotation'] = ($_GET['setSecondaryAnnotation'] == '~~UNSET' ? null : $_GET['setSecondaryAnnotation']);
	if (isset($_GET['setTertiaryAnnotation']))
		$changes['tertiary_annotation']  = ($_GET['setTertiaryAnnotation']  == '~~UNSET' ? null : $_GET['setTertiaryAnnotation']);
	if (isset($_GET['setMaptable']))
		$changes['tertiary_annotation_tablehandle'] = ($_GET['setMaptable'] == '~~UNSET' ? null : $_GET['setMaptable']);
	if (isset($_GET['setComboAnnotation']))
		$changes['combo_annotation']     = ($_GET['setComboAnnotation']     == '~~UNSET' ? null : $_GET['setComboAnnotation']);
	
	if (! empty($changes))
		update_corpus_ceql_bindings($Corpus->id, $changes);
	
	$next_location = "index.php?ui=manageAnnotation";
	
	break;
	
	
	
	
	/*
	 * ===========================
	 * GLOSS VISUALISATION ACTIONS
	 * ===========================
	 */

case 'updateGloss':

	$annotations = list_annotations_as_desc_map($Corpus->handle);

	if (!empty($_GET['updateGlossAnnotation']))
	{
		/* force 'show where' to be "neither" if no annotation specified. */
		if ($_GET['updateGlossAnnotation'] == '~~none~~')
		{
			$_GET['updateGlossShowWhere'] = 'neither';
			/* "none" is represented as "null" in the sql table */
			$_GET['updateGlossAnnotation'] = null;
		}

		/* we overwrite the values in the global object too so that after
		 * we update the database, the global object still matches it
		 * (this is really just for convenience as the glocal object is not 
		 * used in this script) */
		switch($_GET['updateGlossShowWhere'])
		{
		case 'both':
			$Corpus->visualise_gloss_in_context = true;
			$Corpus->visualise_gloss_in_concordance = true;
			break;
		case 'concord':
			$Corpus->visualise_gloss_in_context = false;
			$Corpus->visualise_gloss_in_concordance = true;
			break;
		case 'context':
			$Corpus->visualise_gloss_in_context = true;
			$Corpus->visualise_gloss_in_concordance = false;
			break;
		default:
			$Corpus->visualise_gloss_in_context = false;
			$Corpus->visualise_gloss_in_concordance = false;
			break;
		}

		if (array_key_exists($_GET['updateGlossAnnotation'], $annotations) || empty($_GET['updateGlossAnnotation']))
		{
			$Corpus->visualise_gloss_annotation = $_GET['updateGlossAnnotation'];
			update_corpus_visualisation_gloss(  $Corpus->id, 
												$Corpus->visualise_gloss_in_concordance, 
												$Corpus->visualise_gloss_in_context, 
												$Corpus->visualise_gloss_annotation
												);
		}
		else
			exiterror("A non-existent annotation was specified to be used for glossing.");
	}
	else
		exiterror("Missing parameter; CQPweb aborts.");

	$next_location = 'index.php?ui=manageVisualisation';

	break;


case 'updateTranslate':

	$s_attributes = list_xml_all($Corpus->handle);

	if (isset($_GET['updateTranslateXML']))
	{
		/* see updateGloss above for the rationale */
		if ($_GET['updateTranslateXML'] == '~~none~~')
		{
			$_GET['updateTranslateShowWhere'] = 'neither';
			$_GET['updateTranslateXML'] = null;
		}

		/* for clarity - we do the business by overwriting the global object. */
		switch($_GET['updateTranslateShowWhere'])
		{
		case 'both':
			$Corpus->visualise_translate_in_context = true;
			$Corpus->visualise_translate_in_concordance = true;
			break;
		case 'concord':
			$Corpus->visualise_translate_in_context = false;
			$Corpus->visualise_translate_in_concordance = true;
			break;
		case 'context':
			$Corpus->visualise_translate_in_context = true;
			$Corpus->visualise_translate_in_concordance = false;
			break;
		default:
			$Corpus->visualise_translate_in_context = false;
			$Corpus->visualise_translate_in_concordance = false;
			break;
		}
		if (array_key_exists($_GET['updateTranslateXML'], $s_attributes) || empty($_GET['updateTranslateXML']))
		{
			$Corpus->visualise_translate_s_att = $_GET['updateTranslateXML'];
			update_corpus_visualisation_translate($Corpus->id,
												  $Corpus->visualise_translate_in_concordance, 
												  $Corpus->visualise_translate_in_context, 
												  $Corpus->visualise_translate_s_att);
		}
		else
			exiterror("A non-existent s-attribute was specified to be used for translation.");
	}
	else
		exiterror("Missing parameter; CQPweb aborts.");

	$next_location = 'index.php?ui=manageVisualisation';

	break;


case 'updatePositionLabelAttribute':
	
	$s_attributes = list_xml_with_values($Corpus->handle);
	unset($s_attributes['text_id']);
	
	if (isset($_GET['newPositionLabelAttribute']))
	{
		$show = true;
		$attribute = $_GET['newPositionLabelAttribute'];
		
		if ($attribute == '~~none~~')
		{
			$show = false;
			$attribute = null;
		}
		else if ( !isset($s_attributes[$attribute]) )
			exiterror("An invalid or non-existent s-attribute was specified for position labels.");
		
		/* so we know at this point that $attribute contains an OK s-att */
		update_corpus_visualisation_position_labels($Corpus->id, $show, $attribute);
	}
	else
		exiterror("No new s-attribute was specified for position labels.");
	
	$next_location = 'index.php?ui=manageVisualisation';
	
	break;
	
	
	
	/*
	 * =========================
	 * XML VISUALISATION ACTIONS
	 * =========================
	 */
	
	
case 'updateBreakOnPunc':
	
	if (!isset($_GET['break']))
		exiterror('No new value supplied for break-on-punctuation setting');
	else
		do_sql_query("update corpus_info set visualise_break_context_on_punc = " 
							. ($_GET['break'] === '1' ? '1' : '0') 
							. " where corpus = '{$Corpus->handle}'");
	
	$next_location = 'index.php?ui=manageXmlViz';
	
	break;
	
	
case 'addXmlVizConcJS':
case 'addXmlVizContextJS':
case 'addXmlVizConcCSS':
case 'addXmlVizContextCSS':
	
	/* INTENTIONAL case fall-thru for code efficiency....... */
	
	list(, $ext, $field) = parse_script_action_for_extra_code_vars($script_action);
	$dir = 'js' == $ext ? 'jsc' : 'css'; 
	
	$unfound_msg = 
		'js' == $ext 
			? "The JavaScript file you specified wasn't found in the folder for extra clientside code." 
			: "The CSS file you specfiied wasn't found in the folder for extra CSS stylesheets."
			;
	
	$previous = preg_split('/~/', $Corpus->$field, -1, PREG_SPLIT_NO_EMPTY);
	
	if (isset($_GET['newFile']))
	{
		$_GET['newFile'] = preg_replace("/\.$ext\Z/", '', $_GET['newFile']);
		
		if (file_exists(get_url_prefix() . "$dir/extra/{$_GET['newFile']}.$ext"))
		{
			$previous[] = $_GET['newFile'];
			sort($previous);
			$newval = escape_sql(implode('~', array_unique($previous)));
			do_sql_query("update corpus_info set `$field` = '$newval' where id = {$Corpus->id}");
		}
		else
			exiterror($unfound_msg);
	}
	else
		exiterror("No filename specified for extra code!");
	
	$next_location = 'index.php?ui=manageXmlViz';
	
	break;


case 'removeXmlVizConcJS':
case 'removeXmlVizConcCSS':
case 'removeXmlVizContextJS':
case 'removeXmlVizContextCSS':
	
	/* INTENTIONAL case fall-thru for code efficiency....... */
	
	list(, $ext, $field) = parse_script_action_for_extra_code_vars($script_action);
	
	$previous = preg_split('/~/', $Corpus->$field, -1, PREG_SPLIT_NO_EMPTY);
	
	if (isset($_GET['fileRemove']))
	{
		if (false !== ($k = array_search($_GET['fileRemove'], $previous)))
		{
			unset($previous[$k]);
			$newval = escape_sql(implode('~', $previous));
			do_sql_query("update corpus_info set `$field` = '$newval' where `id` = {$Corpus->id}");
		}
	}
	else
		exiterror("No filename supplied!");
	
	$next_location = 'index.php?ui=manageXmlViz';
	
	break;
	
	
case 'importXmlViz':
	
	if (! isset($_GET['templateViz']))
		exiterror("Badly formatted import-template request");
	
	$source_template = (int)$_GET['templateViz'];
	$target_corpus = $Corpus->handle;
	
	xml_visualisation_import_from_template($source_template, $target_corpus);
	
	$next_location = 'index.php?ui=manageXmlViz';
	
	break;
	
	
case 'createXmlViz':
	
	if (!isset($_GET['xmlVizElement']) || ! array_key_exists($_GET['xmlVizElement'], list_xml_all($Corpus->handle)))
		exiterror("Non-valid XML attribute was specified!");
	
	if (!isset($_GET['xmlVizIsStartTag'], $_GET['xmlVizHtml'], $_GET['xmlVizUseInConc'], $_GET['xmlVizUseInContext']))
		exiterror("Malformed input for creation of an XML visualisation!");
	
	$condition = (empty($_GET['xmlVizCondition']) ? '' : $_GET['xmlVizCondition']);
	
	xml_visualisation_create(	$Corpus->handle, 
								$_GET['xmlVizElement'], 
								(bool) $_GET['xmlVizIsStartTag'], 
								$condition, 
								$_GET['xmlVizHtml'], 
								(bool) $_GET['xmlVizUseInConc'], 
								(bool) $_GET['xmlVizUseInContext'],
								(bool) $_GET['xmlVizUseInDownload']
							);
	
	$next_location = 'index.php?ui=manageXmlViz';
	
	break;
	
	
case 'updateXmlViz':
	
	if (!isset($_GET['vizToUpdate']))
		exiterror("Incomplete update request: cannot update unspecified visualisation.");
	
	/* update the html */
	
	if (isset($_GET['xmlVizRevisedHtml']))
		xml_visualisation_update_html($_GET['vizToUpdate'], $_GET['xmlVizRevisedHtml']);
	
	/* update use in concordance / context / downloadsettings */
	
	if (isset($_GET['xmlVizUseInConc']))
		xml_visualisation_use_in_concordance($_GET['vizToUpdate'], (bool) $_GET['xmlVizUseInConc']);
	if (isset($_GET['xmlVizUseInContext']))
		xml_visualisation_use_in_context($_GET['vizToUpdate'], (bool) $_GET['xmlVizUseInContext']);
	if (isset($_GET['xmlVizUseInDownload']))
		xml_visualisation_use_in_download($_GET['vizToUpdate'], (bool) $_GET['xmlVizUseInDownload']);
	
	$next_location = 'index.php?ui=manageXmlViz';
	
	break;
	
	
case 'deleteXmlViz':
	
	if (! isset($_GET['toDelete']))
		exiterror("No visualisation to delete was provided!");

	xml_visualisation_delete((int) $_GET['toDelete'], true);
	
	$next_location = 'index.php?ui=manageXmlViz';
	
	break;





	/*
	 * =======================================
	 * CONCORDANCE/CONTEXT ANNOTATION DATA VIZ
	 * =======================================
	 */




case 'updateVizDataInConc':
case 'updateVizDataInContext':
	
	if (!isset($_GET['annotID']))
		exiterror("No annotation ID specified!");
	
	$func = 'update_annotation_viz_data_in_'.strtolower(str_replace('updateVizDataIn', '', $script_action));
	
	$func($_GET['annotID'], (bool)($_GET['val'] ?? false));
	
	$next_location = 'index.php?ui=manageVisualisation';

	break;
	
	
	
	
	/*
	 * ==========================
	 * ADD DATA TO CORPUS ACTIONS
	 * ==========================
	 */
	
	
	
case 'extraSatt':
	
	if (!isset($_GET['addType']))
		exiterror("Missing parameter: the type of s-attribute to add was not specified.");
	
	/* 
	 * FALL-THRU: because these two actions share so much in common. 
	 * The GET parameters are either the same, or else can be ignored.
	 * The checks above are the only bits exclusive to S. 
	 */
	
case 'extraPatt':
	
	if (!isset($_GET['newAttHandle']))
		exiterror("No handle was specified for the new attribute.");

	$handle = $_GET['newAttHandle'];
	
	if ('extraPatt' == $script_action)
		assert_good_p_attribute_handle($handle);
	else
		assert_good_s_attribute_handle($handle);
	
	$description = $_GET['newAttDesc']   ?? '';
	$tagset      = $_GET['newAttTagset'] ?? '';
	$url         = $_GET['newAttUrl']    ?? '';
	
	$needs_ft    = (bool)($_GET['newAttFtR']      ?? false);
	$acc_sens    = (bool)($_GET['newAttAccSens']  ?? false);
	$case_sens   = (bool)($_GET['newAttCaseSens'] ?? false);
	$is_fs       = (bool)($_GET['newAttIsFS']     ?? false);

	if (!isset($_GET['dataFile']))
		exiterror("No data file was specified for the new attribute.");
	$path = "{$Config->dir->upload}/{$_GET['dataFile']}";
	if (!is_file($path))
		exiterror("A nonexistent input file for the new attribute was specified.");

	/* now use an extra IF to differentiate P from S */

	if ('extraPatt' == $script_action)
	{
		add_new_annotation_to_corpus($Corpus->id, $handle, $description, $tagset, $url, $needs_ft, $acc_sens, $case_sens, $is_fs, $path);
		if ($needs_ft)
			/* lots of frequency data will have fbeen invaldiated. */
			$next_location = 'index.php?ui=manageFreqLists';
		else
			$next_location = 'index.php?ui=manageAnnotation';
	}
	else
	{
		if ('~newElement' == $_GET['addType'])
			add_new_xml_to_corpus($Corpus->handle, $handle, $handle, $description, METADATA_TYPE_NONE, $path);
		
		else if (preg_match('/^value~(\w+)$/', $_GET['addType'], $m))
		{
			$att_family = $m[1];
			
			/* if the user has already given the prefix, don't add it. But if they haven't, add it. */
			
			if (!preg_match("/^{$att_family}_/", $handle))
				$handle = $att_family . '_' . $handle;
			
			$dt = (int)($_GET["datatype"] ?? METADATA_TYPE_FREETEXT);
			if (!is_valid_metadata_datatype($dt))
				exiterror("Invalid attribute datatype supplied for new s-attribute!");
			
			add_new_xml_to_corpus($Corpus->handle, $handle, $att_family, $description, $dt, $path);
		}
		
		else
			exiterror("An invalid type of s-attribute was specified to be added.");
		
		$next_location = 'index.php?ui=manageXml';
	}
	
	break;



case 'extraMeta':

	if (!isset($_GET['newFieldHandle']))
		exiterror("No handle was specified for the new metadata field.");
	assert_good_handle($handle = $_GET['newFieldHandle'], HANDLE_MAX_FIELD);

	if (!isset($_GET['newFieldDesc']))
		$description = '';
	else
		$description = $_GET['newFieldDesc'];

	if (!isset($_GET['dataFile']))
		exiterror("No data file was specified for the new metadata field.");
	$path = "{$Config->dir->upload}/{$_GET['dataFile']}";
	if (!is_file($path))
		exiterror("A nonexistent input file for the new metadata field was specfied.");

	$dt = (int)($_GET["datatype"] ?? METADATA_TYPE_FREETEXT);
	if (!is_valid_metadata_datatype($dt, true))
		exiterror("Invalid attribute datatype supplied for new s-attribute!");

	if (!isset($_GET['target']))
		exiterror("Missing parameter: the type of s-attribute to add was not specified.");

	if ('--t' == $_GET['target'])
	{
		/* add field to text metadata */
		add_text_metadata_field($Corpus->handle, $handle, $description, $dt, $path);
	}
	else
	{
		/* add field to idlink metadata */
		$att_handle = $_GET['target'];

		$xml = get_all_xml_info($Corpus->handle);

		if (!array_key_exists($att_handle, $xml))
			exiterror("The specified IDLINK-type XML attribute does not exist.");
		if (METADATA_TYPE_IDLINK != $xml[$att_handle]->datatype)
			exiterror("The XML attribute you specified is not of IDLINK datatype.");

		add_idlink_field($Corpus->handle, $att_handle, $handle, $description, $dt, $path);
	}

	$next_location = 'index.php?ui=manageMetadata';

	break;


default:

	exiterror("No valid action specified for corpus administration.");
	break;


} /* end the main switch */


if (isset($next_location))
	set_next_absolute_location($next_location);

cqpweb_shutdown_environment();

exit(0);


/* ------------- *
 * END OF SCRIPT *
 * ------------- */


/** Utility func used by 8 of the cases in corpus-act.php's main switch. Extracts 3 variables: $which, $ext, $field; returned as non-assoc array. */
function parse_script_action_for_extra_code_vars(string $script_action) : array
{
	$m = null;

	preg_match('/(Conc|Context)(CSS|JS)$/', $script_action, $m);
	$which = strtolower($m[1]);
	$ext   = strtolower($m[2]);
	$field = "visualise_{$which}_extra_{$ext}";

	/* return order: which, ext, field. */
	return [ $which, $ext, $field ];
}


