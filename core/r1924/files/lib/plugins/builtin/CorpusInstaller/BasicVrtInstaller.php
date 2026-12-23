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
 * The BasicVrtInstaller indexes its input files, which are assumed to be vrt files (and not checked).
 * 
 * It allows the following $extra_config:
 *      p_attributes:           ordered array of p attribute handles.
 *      s_attributes:           ordered array of s attribute info, where each array member
 *                              is an array with two components, 'element' and 'attributes', 
 *                              in the format required by CorpusInstallerBase::declare_xml(),
 *                              and defined in the documentation of Annotator::output_xml().
 *      annotation_template_id: Integer ID of template from which to define p-attributes. Overrides "p_attributes".
 *      xml_template_id:        Integer ID of template from which to define s-attributes. Overrides "s_attributes".
 *      binding_list:           mappings for the Ceql bindings to set for different annotations.
 *                              An array where each key = what to bind; key's value = what to bind it to.
 *                              The available keys are:
 * 					'primary_annotation',
 * 					'secondary_annotation',
 * 					'tertiary_annotation',
 * 					'tertiary_annotation_tablehandle',
 * 					'combo_annotation'.
 * TODO at present it's impossible to create extra_config values for binding list and s_attributes via the UI, because it has no direct-JSON mode,
 * so each extra config setting can only be a string.
 * that needs fixing. But for now we can do it via the sql client directly; and the template IDs do the job... mostly.
 *
 * @see CorpusInstallerBase::declare_xml()
 * @see Annotator::output_xml()
 */
class BasicVrtInstaller extends CorpusInstallerBase implements CorpusInstaller
{
	/* these need to be protected not private so that they can be set via parent construct. */
	protected $annotation_template_id;
	protected $xml_template_id;
	protected $p_attributes;
	protected $s_attributes;
	protected $binding_list;

	public function needs_input_files() : bool
	{
		return true;
	}

	public function __construct(array $extra_config = [])
	{
		parent::__construct($extra_config);
	}

	public function description() : string
	{
		return "Corpus installer for VRT files.";
	}

	public function long_description($html = true) : string
	{
		return "This is a basic installer; it does not tag the input text, rather it assumes the input files are already in CQPweb input format (.vrt).";
	}

	public function do_setup() : bool
	{
		if (!$this->check_for_corpus_name())
			return false;

		$this->restrict_input_data(false);

		if (is_null($this->p_attributes))
			$this->p_attributes = [];
		if (!is_null($this->annotation_template_id))
			$this->declare_annotations_from_template($this->annotation_template_id);
		else
			foreach($this->p_attributes as $p)
				if ('word' != $p)
					$this->declare_annotation($p, "Annotation ``$p''", true, true, true, false);
		/* if not using a template, assume all atts are case/accent sensitive and we DO need a freqtable. */

		if (is_null($this->s_attributes))
			$this->s_attributes = [['element'=>'text', 'attributes'=>['id'=>METADATA_TYPE_UNIQUE_ID]]];
		if (!is_null($this->xml_template_id))
			$this->declare_xml_from_template($this->xml_template_id);
		else
		{
			foreach($this->s_attributes as $s)
			{
				/* cqpweb-add-on-suite fix: CQPweb called array_first_key(), which PHP does not have, so building a user corpus stopped */
				$dts_present = is_string(array_key_first($s['attributes']));
				$this->declare_xml($s['element'], $s['attributes'], $dts_present);
			}
		}

		foreach(['primary_annotation','secondary_annotation','tertiary_annotation','tertiary_annotation_tablehandle','combo_annotation'] as $bind)
			if (isset($this->binding_list[$bind]))
				$this->set_binding($bind, $this->binding_list[$bind]);


		/* nowt else needed. Perhaps a format checker at some point? */

		return true;
	}

	public function do_cleanup(bool $delete_input_files = false) : void
	{
		/* nothing needed; this installer never deletes input files. do not call parent. */
	}

}
