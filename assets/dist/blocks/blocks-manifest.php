<?php
// This file is generated. Do not modify it manually.
return array(
	'agent-avatar' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/agent-avatar',
		'version' => '0.1.0',
		'title' => 'Bookster Agent Avatar',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'agent',
			'avatar'
		),
		'icon' => 'image',
		'description' => 'Display agent avatar.',
		'ancestor' => array(
			'bookster/agent-template',
			'bookster/single-agent'
		),
		'attributes' => array(
			'align' => array(
				'type' => 'string'
			),
			'width' => array(
				'type' => 'string'
			),
			'height' => array(
				'type' => 'string'
			),
			'scale' => array(
				'type' => 'string',
				'default' => 'cover'
			)
		),
		'supports' => array(
			'align' => array(
				'left',
				'center',
				'right',
				'wide',
				'full'
			),
			'anchor' => true,
			'color' => array(
				'text' => false,
				'background' => false
			),
			'filter' => array(
				'duotone' => true
			),
			'__experimentalBorder' => array(
				'color' => true,
				'radius' => true,
				'width' => true,
				'__experimentalSkipSerialization' => true,
				'__experimentalDefaultControls' => array(
					'color' => true,
					'radius' => true,
					'width' => true
				)
			),
			'shadow' => array(
				'__experimentalSkipSerialization' => true
			),
			'selectors' => array(
				'border' => '.wp-block-bookster-agent-avatar img',
				'shadow' => '.wp-block-bookster-agent-avatar img',
				'filter' => array(
					'duotone' => '.wp-block-bookster-agent-avatar img'
				)
			),
			'inserter' => false
		),
		'usesContext' => array(
			'bookster/agentId',
			'bookster/agent',
			'bookster/queryId'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'editorStyle' => 'file:./index.css',
		'style' => array(
			'file:./style-index.css'
		),
		'render' => 'file:./render.php'
	),
	'agent-bio' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/agent-bio',
		'version' => '0.1.0',
		'title' => 'Bookster Agent Bio',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'agent',
			'bio'
		),
		'icon' => 'id',
		'description' => 'Display agent bio.',
		'ancestor' => array(
			'bookster/agent-template',
			'bookster/single-agent'
		),
		'attributes' => array(
			'numberOfLines' => array(
				'type' => 'number',
				'default' => 0
			)
		),
		'supports' => array(
			'align' => array(
				'left',
				'center',
				'right',
				'wide',
				'full'
			),
			'anchor' => true,
			'className' => false,
			'color' => array(
				'text' => true,
				'background' => true,
				'gradients' => true,
				'link' => true,
				'__experimentalDefaultControls' => array(
					'background' => true,
					'text' => true
				)
			),
			'filter' => array(
				'duotone' => true
			),
			'__experimentalBorder' => array(
				'color' => true,
				'radius' => true,
				'width' => true,
				'__experimentalSkipSerialization' => true,
				'__experimentalDefaultControls' => array(
					'color' => true,
					'radius' => true,
					'width' => true
				)
			),
			'shadow' => array(
				'__experimentalSkipSerialization' => true
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true,
				'__experimentalDefaultControls' => array(
					'margin' => false,
					'padding' => false
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'textColumns' => true,
				'textIndent' => true,
				'__experimentalFontFamily' => true,
				'__experimentalTextDecoration' => true,
				'__experimentalFontStyle' => true,
				'__experimentalFontWeight' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalTextTransform' => true,
				'__experimentalWritingMode' => true,
				'fitText' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			),
			'inserter' => false
		),
		'usesContext' => array(
			'bookster/agentId',
			'bookster/agent',
			'bookster/queryId'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'render' => 'file:./render.php'
	),
	'agent-name' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/agent-name',
		'version' => '0.1.0',
		'title' => 'Bookster Agent Name',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'agent',
			'name'
		),
		'icon' => 'button',
		'description' => 'Display agent name.',
		'ancestor' => array(
			'bookster/agent-template',
			'bookster/single-agent'
		),
		'attributes' => array(
			'headingLevel' => array(
				'type' => 'number',
				'default' => 2
			)
		),
		'supports' => array(
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => false,
				'gradients' => true,
				'__experimentalSkipSerialization' => false
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'__experimentalFontWeight' => true,
				'__experimentalTextTransform' => true,
				'__experimentalFontFamily' => true
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'inserter' => false
		),
		'usesContext' => array(
			'bookster/agentId',
			'bookster/agent',
			'bookster/queryId'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'render' => 'file:./render.php'
	),
	'badges' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/badges',
		'version' => '0.1.0',
		'title' => 'Badges',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'badges'
		),
		'icon' => 'awards',
		'description' => 'Shows the badges of the service or agent around it, such as Popular or New.',
		'ancestor' => array(
			'bookster/service-template',
			'bookster/single-service',
			'bookster/agent-template',
			'bookster/single-agent'
		),
		'attributes' => array(
			'maxItems' => array(
				'type' => 'number',
				'default' => 0
			),
			'separator' => array(
				'type' => 'string',
				'default' => ', '
			),
			'prefix' => array(
				'type' => 'string',
				'default' => ''
			),
			'suffix' => array(
				'type' => 'string',
				'default' => ''
			)
		),
		'supports' => array(
			'align' => array(
				'left',
				'center',
				'right',
				'wide',
				'full'
			),
			'anchor' => true,
			'color' => array(
				'text' => true,
				'background' => true,
				'gradients' => true,
				'link' => true,
				'__experimentalDefaultControls' => array(
					'background' => true,
					'text' => true
				)
			),
			'__experimentalBorder' => array(
				'color' => true,
				'radius' => true,
				'width' => true,
				'style' => true,
				'__experimentalSkipSerialization' => true,
				'__experimentalDefaultControls' => array(
					'color' => true,
					'radius' => true,
					'width' => true,
					'style' => true
				)
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true,
				'__experimentalDefaultControls' => array(
					'margin' => false,
					'padding' => false
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'textColumns' => true,
				'textIndent' => true,
				'__experimentalFontFamily' => true,
				'__experimentalTextDecoration' => true,
				'__experimentalFontStyle' => true,
				'__experimentalFontWeight' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalTextTransform' => true,
				'__experimentalWritingMode' => true,
				'fitText' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			)
		),
		'styles' => array(
			array(
				'name' => 'chip',
				'label' => 'Chip',
				'isDefault' => true
			),
			array(
				'name' => 'text',
				'label' => 'Text'
			)
		),
		'usesContext' => array(
			'bookster/serviceId',
			'bookster/service',
			'bookster/agentId',
			'bookster/agent',
			'bookster/queryId',
			'bookster/recordKey'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'style' => array(
			'file:./style-editor.css'
		),
		'render' => 'file:./render.php'
	),
	'booking-button' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/booking-button',
		'version' => '0.1.0',
		'title' => 'Bookster Booking Button',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'button'
		),
		'icon' => 'button',
		'description' => 'Bookster Booking Button.',
		'example' => array(
			
		),
		'usesContext' => array(
			'bookster/serviceId',
			'bookster/agentId',
			'bookster/locationId',
			'bookster/queryId'
		),
		'attributes' => array(
			'tagName' => array(
				'type' => 'string',
				'enum' => array(
					'button'
				),
				'default' => 'button'
			),
			'type' => array(
				'type' => 'string',
				'default' => 'button'
			),
			'textAlign' => array(
				'type' => 'string'
			),
			'text' => array(
				'type' => 'string'
			),
			'placeholder' => array(
				'type' => 'string'
			),
			'backgroundColor' => array(
				'type' => 'string'
			),
			'textColor' => array(
				'type' => 'string'
			),
			'headingLevel' => array(
				'type' => 'number',
				'default' => 0
			)
		),
		'supports' => array(
			'anchor' => true,
			'align' => false,
			'alignWide' => false,
			'color' => array(
				'__experimentalSkipSerialization' => true,
				'gradients' => true,
				'__experimentalDefaultControls' => array(
					'background' => true,
					'text' => true
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'__experimentalFontFamily' => true,
				'__experimentalFontWeight' => true,
				'__experimentalFontStyle' => true,
				'__experimentalTextTransform' => true,
				'__experimentalTextDecoration' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			),
			'reusable' => false,
			'shadow' => array(
				'__experimentalSkipSerialization' => true
			),
			'spacing' => array(
				'__experimentalSkipSerialization' => true,
				'padding' => array(
					'horizontal',
					'vertical'
				),
				'margin' => array(
					'horizontal',
					'vertical'
				),
				'__experimentalDefaultControls' => array(
					'padding' => true,
					'margin' => true
				)
			),
			'__experimentalBorder' => array(
				'color' => true,
				'radius' => true,
				'style' => true,
				'width' => true,
				'__experimentalSkipSerialization' => true,
				'__experimentalDefaultControls' => array(
					'color' => true,
					'radius' => true,
					'style' => true,
					'width' => true
				)
			),
			'__experimentalSelector' => '.wp-block-button .wp-block-button__link',
			'interactivity' => array(
				'clientNavigation' => true
			)
		),
		'textdomain' => 'bookster',
		'styles' => array(
			array(
				'name' => 'fill',
				'label' => 'Fill',
				'isDefault' => true
			),
			array(
				'name' => 'outline',
				'label' => 'Outline'
			),
			array(
				'name' => 'text',
				'label' => 'Text'
			)
		),
		'editorScript' => 'file:./index.js',
		'viewScriptModule' => '@bookster/block-booking-button',
		'style' => array(
			'wp-block-button',
			'wp-block-buttons',
			'file:./style-index.css'
		)
	),
	'booking-form' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/booking-form',
		'version' => '0.1.0',
		'title' => 'Bookster Booking Form',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'form'
		),
		'icon' => 'dashboard',
		'description' => 'Bookster Booking Form.',
		'example' => array(
			
		),
		'usesContext' => array(
			'bookster/serviceId',
			'bookster/agentId',
			'bookster/locationId'
		),
		'attributes' => array(
			'height' => array(
				'type' => 'number',
				'default' => 670
			)
		),
		'supports' => array(
			'anchor' => true,
			'html' => true,
			'spacing' => array(
				'margin' => true,
				'padding' => true
			)
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./index.js',
		'viewScriptModule' => '@bookster/block-booking-form',
		'styles' => array(
			
		)
	),
	'customer-dashboard' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/customer-dashboard',
		'version' => '0.1.0',
		'title' => 'Bookster Customer Dashboard',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'customer',
			'dashboard'
		),
		'icon' => 'dashboard',
		'description' => 'Bookster Customer Dashboard.',
		'example' => array(
			
		),
		'attributes' => array(
			'width' => array(
				'type' => 'number',
				'default' => 'auto'
			),
			'height' => array(
				'type' => 'number',
				'default' => 640
			)
		),
		'supports' => array(
			'align' => array(
				'wide',
				'full'
			),
			'anchor' => true,
			'html' => true,
			'spacing' => array(
				'margin' => true,
				'padding' => true
			)
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./index.js',
		'viewScriptModule' => '@bookster/block-customer-dashboard',
		'styles' => array(
			
		)
	),
	'gallery' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/gallery',
		'version' => '0.1.0',
		'title' => 'Gallery',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'gallery',
			'photos'
		),
		'icon' => 'format-gallery',
		'description' => 'Shows the gallery of the service, agent or location around it.',
		'ancestor' => array(
			'bookster/service-template',
			'bookster/single-service',
			'bookster/agent-template',
			'bookster/single-agent',
			'bookster/location-template',
			'bookster/single-location'
		),
		'attributes' => array(
			'columns' => array(
				'type' => 'number',
				'default' => 3
			),
			'maxItems' => array(
				'type' => 'number',
				'default' => 0
			),
			'lightbox' => array(
				'type' => 'boolean',
				'default' => false
			)
		),
		'supports' => array(
			'align' => array(
				'wide',
				'full'
			),
			'anchor' => true,
			'spacing' => array(
				'margin' => true,
				'padding' => true
			)
		),
		'usesContext' => array(
			'bookster/serviceId',
			'bookster/service',
			'bookster/agentId',
			'bookster/agent',
			'bookster/locationId',
			'bookster/location',
			'bookster/queryId',
			'bookster/recordKey'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'render' => 'file:./render.php'
	),
	'highlights' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/highlights',
		'version' => '0.1.0',
		'title' => 'Highlights',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'highlights'
		),
		'icon' => 'yes-alt',
		'description' => 'Shows the highlights of the service, agent or location around it: what\'s included, qualifications or amenities.',
		'ancestor' => array(
			'bookster/service-template',
			'bookster/single-service',
			'bookster/agent-template',
			'bookster/single-agent',
			'bookster/location-template',
			'bookster/single-location'
		),
		'attributes' => array(
			'maxItems' => array(
				'type' => 'number',
				'default' => 0
			)
		),
		'supports' => array(
			'align' => array(
				'left',
				'center',
				'right',
				'wide',
				'full'
			),
			'anchor' => true,
			'color' => array(
				'text' => true,
				'background' => true,
				'gradients' => true,
				'link' => true,
				'__experimentalDefaultControls' => array(
					'background' => true,
					'text' => true
				)
			),
			'__experimentalBorder' => array(
				'color' => true,
				'radius' => true,
				'width' => true,
				'style' => true,
				'__experimentalSkipSerialization' => true,
				'__experimentalDefaultControls' => array(
					'color' => true,
					'radius' => true,
					'width' => true,
					'style' => true
				)
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true,
				'__experimentalDefaultControls' => array(
					'margin' => false,
					'padding' => false
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'textColumns' => true,
				'textIndent' => true,
				'__experimentalFontFamily' => true,
				'__experimentalTextDecoration' => true,
				'__experimentalFontStyle' => true,
				'__experimentalFontWeight' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalTextTransform' => true,
				'__experimentalWritingMode' => true,
				'fitText' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			)
		),
		'styles' => array(
			array(
				'name' => 'list',
				'label' => 'List',
				'isDefault' => true
			),
			array(
				'name' => 'chip',
				'label' => 'Chip'
			)
		),
		'usesContext' => array(
			'bookster/serviceId',
			'bookster/service',
			'bookster/agentId',
			'bookster/agent',
			'bookster/locationId',
			'bookster/location',
			'bookster/queryId',
			'bookster/recordKey'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'style' => array(
			'file:./style-editor.css'
		),
		'render' => 'file:./render.php'
	),
	'service-category' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/service-category',
		'version' => '0.1.0',
		'title' => 'Bookster Service Category',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'service',
			'category'
		),
		'icon' => 'category',
		'description' => 'Display service category.',
		'ancestor' => array(
			'bookster/service-template',
			'bookster/single-service'
		),
		'supports' => array(
			'align' => array(
				'left',
				'center',
				'right',
				'wide',
				'full'
			),
			'anchor' => true,
			'className' => false,
			'color' => array(
				'text' => true,
				'background' => true,
				'gradients' => true,
				'link' => true,
				'__experimentalDefaultControls' => array(
					'background' => true,
					'text' => true
				)
			),
			'filter' => array(
				'duotone' => true
			),
			'__experimentalBorder' => array(
				'color' => true,
				'radius' => true,
				'width' => true,
				'__experimentalSkipSerialization' => true,
				'__experimentalDefaultControls' => array(
					'color' => true,
					'radius' => true,
					'width' => true
				)
			),
			'shadow' => array(
				'__experimentalSkipSerialization' => true
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true,
				'__experimentalDefaultControls' => array(
					'margin' => false,
					'padding' => false
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'textColumns' => true,
				'textIndent' => true,
				'__experimentalFontFamily' => true,
				'__experimentalTextDecoration' => true,
				'__experimentalFontStyle' => true,
				'__experimentalFontWeight' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalTextTransform' => true,
				'__experimentalWritingMode' => true,
				'fitText' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			),
			'inserter' => false
		),
		'usesContext' => array(
			'bookster/serviceId',
			'bookster/service',
			'bookster/queryId'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'render' => 'file:./render.php'
	),
	'service-collection' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/service-collection',
		'version' => '0.1.0',
		'title' => 'Bookster Service Collection',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'service',
			'collection'
		),
		'icon' => 'grid',
		'description' => 'Display service collection.',
		'attributes' => array(
			'queryId' => array(
				'type' => 'string',
				'default' => 'services-0'
			),
			'displayLayout' => array(
				'type' => 'object',
				'default' => array(
					'layout' => 'grid',
					'columns' => 3
				)
			),
			'perPage' => array(
				'type' => 'number',
				'default' => 9
			),
			'filterType' => array(
				'type' => 'string',
				'default' => 'default'
			),
			'serviceIds' => array(
				'type' => 'array',
				'items' => array(
					'type' => 'number'
				),
				'default' => array(
					
				)
			),
			'categoryId' => array(
				'type' => 'number',
				'default' => 0
			)
		),
		'providesContext' => array(
			'bookster/displayLayout' => 'displayLayout',
			'bookster/collectionStyle' => 'style',
			'bookster/queryId' => 'queryId',
			'bookster/perPage' => 'perPage',
			'bookster/filterType' => 'filterType',
			'bookster/serviceIds' => 'serviceIds',
			'bookster/categoryId' => 'categoryId'
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'supports' => array(
			'align' => array(
				'wide',
				'full'
			),
			'html' => false,
			'spacing' => array(
				'blockGap' => array(
					'__experimentalDefault' => '2em',
					'sides' => array(
						'horizontal',
						'vertical'
					)
				),
				'margin' => true,
				'padding' => true,
				'__experimentalDefaultControls' => array(
					'padding' => true,
					'blockGap' => true
				)
			)
		)
	),
	'service-collection-filter' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/service-collection-filter',
		'version' => '0.1.0',
		'title' => 'Bookster Service Collection Filter',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'service',
			'category',
			'filter'
		),
		'icon' => 'filter',
		'description' => 'Display the list of service categories as filter pills.',
		'attributes' => array(
			'queryId' => array(
				'type' => 'string',
				'default' => 'services-0'
			),
			'categoryScope' => array(
				'type' => 'string',
				'enum' => array(
					'all',
					'agent'
				),
				'default' => 'all'
			)
		),
		'usesContext' => array(
			'bookster/agentId'
		),
		'supports' => array(
			'align' => array(
				'left',
				'center',
				'right',
				'wide',
				'full'
			),
			'anchor' => true,
			'spacing' => array(
				'margin' => true,
				'padding' => true
			),
			'typography' => array(
				'fontSize' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			)
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'editorStyle' => 'file:./editor.css',
		'style' => array(
			'file:./style-editor.css'
		),
		'render' => 'file:./render.php',
		'viewScriptModule' => 'file:./store.js'
	),
	'service-description' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/service-description',
		'version' => '0.1.0',
		'title' => 'Bookster Service Description',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'service',
			'description'
		),
		'icon' => 'term-description',
		'description' => 'Display service description.',
		'ancestor' => array(
			'bookster/service-template',
			'bookster/single-service'
		),
		'attributes' => array(
			'numberOfLines' => array(
				'type' => 'number',
				'default' => 0
			)
		),
		'supports' => array(
			'align' => array(
				'left',
				'center',
				'right',
				'wide',
				'full'
			),
			'anchor' => true,
			'className' => false,
			'color' => array(
				'text' => true,
				'background' => true,
				'gradients' => true,
				'link' => true,
				'__experimentalDefaultControls' => array(
					'background' => true,
					'text' => true
				)
			),
			'filter' => array(
				'duotone' => true
			),
			'__experimentalBorder' => array(
				'color' => true,
				'radius' => true,
				'width' => true,
				'__experimentalSkipSerialization' => true,
				'__experimentalDefaultControls' => array(
					'color' => true,
					'radius' => true,
					'width' => true
				)
			),
			'shadow' => array(
				'__experimentalSkipSerialization' => true
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true,
				'__experimentalDefaultControls' => array(
					'margin' => false,
					'padding' => false
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'textColumns' => true,
				'textIndent' => true,
				'__experimentalFontFamily' => true,
				'__experimentalTextDecoration' => true,
				'__experimentalFontStyle' => true,
				'__experimentalFontWeight' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalTextTransform' => true,
				'__experimentalWritingMode' => true,
				'fitText' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			),
			'inserter' => false
		),
		'usesContext' => array(
			'bookster/serviceId',
			'bookster/service',
			'bookster/queryId'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'render' => 'file:./render.php'
	),
	'service-duration' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/service-duration',
		'version' => '0.1.0',
		'title' => 'Bookster Service Duration',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'service',
			'duration'
		),
		'icon' => 'clock',
		'description' => 'Display service duration.',
		'attributes' => array(
			'durationUnit' => array(
				'type' => 'string',
				'default' => 'minutes'
			)
		),
		'ancestor' => array(
			'bookster/service-template',
			'bookster/single-service'
		),
		'supports' => array(
			'align' => array(
				'wide',
				'full'
			),
			'anchor' => true,
			'className' => false,
			'__experimentalBorder' => array(
				'color' => true,
				'radius' => true,
				'style' => true,
				'width' => true
			),
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => true,
				'gradients' => true,
				'__experimentalDefaultControls' => array(
					'background' => true,
					'text' => true
				)
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true,
				'__experimentalDefaultControls' => array(
					'margin' => false,
					'padding' => false
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'textColumns' => true,
				'textIndent' => true,
				'__experimentalFontFamily' => true,
				'__experimentalTextDecoration' => true,
				'__experimentalFontStyle' => true,
				'__experimentalFontWeight' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalTextTransform' => true,
				'__experimentalWritingMode' => true,
				'fitText' => true,
				'__experimentalSkipSerialization' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			),
			'inserter' => false
		),
		'usesContext' => array(
			'bookster/serviceId',
			'bookster/service',
			'bookster/queryId'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'render' => 'file:./render.php'
	),
	'service-image' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/service-image',
		'version' => '0.1.0',
		'title' => 'Bookster Service Image',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'service'
		),
		'icon' => 'image',
		'description' => 'Display service image.',
		'attributes' => array(
			'align' => array(
				'type' => 'string'
			),
			'width' => array(
				'type' => 'string'
			),
			'height' => array(
				'type' => 'string'
			),
			'scale' => array(
				'type' => 'string',
				'default' => 'cover'
			)
		),
		'ancestor' => array(
			'bookster/service-template',
			'bookster/single-service'
		),
		'supports' => array(
			'inserter' => false,
			'align' => array(
				'left',
				'center',
				'right',
				'wide',
				'full'
			),
			'anchor' => true,
			'color' => array(
				'text' => false,
				'background' => false
			),
			'filter' => array(
				'duotone' => true
			),
			'spacing' => array(
				'margin' => true
			),
			'dimensions' => array(
				'aspectRatio' => true,
				'__experimentalSkipSerialization' => true
			),
			'__experimentalBorder' => array(
				'color' => true,
				'radius' => true,
				'width' => true,
				'__experimentalSkipSerialization' => true,
				'__experimentalDefaultControls' => array(
					'color' => true,
					'radius' => true,
					'width' => true
				)
			),
			'shadow' => array(
				'__experimentalSkipSerialization' => true
			)
		),
		'selectors' => array(
			'border' => '.wp-block-bookster-service-image img',
			'shadow' => '.wp-block-bookster-service-image img',
			'filter' => array(
				'duotone' => '.wp-block-bookster-service-image img'
			)
		),
		'usesContext' => array(
			'bookster/serviceId',
			'bookster/service',
			'bookster/queryId'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'editorStyle' => 'file:./index.css',
		'style' => array(
			'file:./style-index.css'
		),
		'render' => 'file:./render.php'
	),
	'service-price' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/service-price',
		'version' => '0.1.0',
		'title' => 'Bookster Service Price',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'service',
			'price'
		),
		'icon' => 'money-alt',
		'description' => 'Display service price.',
		'ancestor' => array(
			'bookster/service-template',
			'bookster/single-service'
		),
		'supports' => array(
			'align' => array(
				'wide',
				'full'
			),
			'anchor' => true,
			'className' => false,
			'__experimentalBorder' => array(
				'color' => true,
				'radius' => true,
				'style' => true,
				'width' => true
			),
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => true,
				'gradients' => true,
				'__experimentalDefaultControls' => array(
					'background' => true,
					'text' => true
				)
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true,
				'__experimentalDefaultControls' => array(
					'margin' => false,
					'padding' => false
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'textColumns' => true,
				'textIndent' => true,
				'__experimentalFontFamily' => true,
				'__experimentalTextDecoration' => true,
				'__experimentalFontStyle' => true,
				'__experimentalFontWeight' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalTextTransform' => true,
				'__experimentalWritingMode' => true,
				'fitText' => true,
				'__experimentalSkipSerialization' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			),
			'inserter' => false
		),
		'usesContext' => array(
			'bookster/serviceId',
			'bookster/service',
			'bookster/queryId'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'render' => 'file:./render.php'
	),
	'service-tags' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/service-tags',
		'version' => '0.1.0',
		'title' => 'Bookster Service Tags',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'service',
			'tags'
		),
		'icon' => 'tag',
		'description' => 'Display service tags.',
		'ancestor' => array(
			'bookster/service-template',
			'bookster/single-service'
		),
		'supports' => array(
			'inserter' => false,
			'align' => array(
				'left',
				'center',
				'right',
				'wide',
				'full'
			),
			'anchor' => true,
			'className' => false,
			'color' => array(
				'text' => true,
				'background' => true,
				'gradients' => true,
				'link' => true,
				'__experimentalDefaultControls' => array(
					'background' => true,
					'text' => true
				)
			),
			'filter' => array(
				'duotone' => true
			),
			'__experimentalBorder' => array(
				'color' => true,
				'radius' => true,
				'width' => true,
				'style' => true,
				'__experimentalSkipSerialization' => true,
				'__experimentalDefaultControls' => array(
					'color' => true,
					'radius' => true,
					'width' => true,
					'style' => true
				)
			),
			'shadow' => array(
				'__experimentalSkipSerialization' => true
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true,
				'__experimentalDefaultControls' => array(
					'margin' => false,
					'padding' => false
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'textColumns' => true,
				'textIndent' => true,
				'__experimentalFontFamily' => true,
				'__experimentalTextDecoration' => true,
				'__experimentalFontStyle' => true,
				'__experimentalFontWeight' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalTextTransform' => true,
				'__experimentalWritingMode' => true,
				'fitText' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			)
		),
		'usesContext' => array(
			'bookster/serviceId',
			'bookster/service',
			'bookster/queryId'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'style' => array(
			'file:./style-editor.css'
		),
		'render' => 'file:./render.php'
	),
	'service-template' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/service-template',
		'version' => '0.1.0',
		'title' => 'Bookster Service Template',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'service'
		),
		'icon' => 'button',
		'description' => 'Bookster service template.',
		'ancestor' => array(
			'bookster/service-collection'
		),
		'attributes' => array(
			
		),
		'usesContext' => array(
			'bookster/displayLayout',
			'bookster/collectionStyle',
			'bookster/queryId',
			'bookster/perPage',
			'bookster/filterType',
			'bookster/serviceIds',
			'bookster/categoryId',
			'bookster/agentId'
		),
		'supports' => array(
			
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => array(
			'file:./editor.js'
		),
		'style' => 'file:./style-editor.css',
		'render' => 'file:./render.php'
	),
	'service-title' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/service-title',
		'version' => '0.1.0',
		'title' => 'Bookster Service Title',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'service'
		),
		'icon' => 'button',
		'description' => 'Display service title.',
		'ancestor' => array(
			'bookster/service-template',
			'bookster/single-service'
		),
		'attributes' => array(
			'headingLevel' => array(
				'type' => 'number',
				'default' => 2
			)
		),
		'supports' => array(
			'align' => array(
				'wide',
				'full'
			),
			'anchor' => true,
			'className' => false,
			'__experimentalBorder' => array(
				'color' => true,
				'radius' => true,
				'style' => true,
				'width' => true
			),
			'color' => array(
				'text' => true,
				'background' => true,
				'link' => true,
				'gradients' => true,
				'__experimentalSkipSerialization' => false,
				'__experimentalDefaultControls' => array(
					'background' => true,
					'text' => true
				)
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true,
				'__experimentalDefaultControls' => array(
					'margin' => false,
					'padding' => false
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'textColumns' => true,
				'textIndent' => true,
				'__experimentalFontFamily' => true,
				'__experimentalTextDecoration' => true,
				'__experimentalFontStyle' => true,
				'__experimentalFontWeight' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalTextTransform' => true,
				'__experimentalWritingMode' => true,
				'fitText' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			),
			'inserter' => false
		),
		'usesContext' => array(
			'bookster/serviceId',
			'bookster/service',
			'bookster/queryId'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'render' => 'file:./render.php'
	),
	'single-agent' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/single-agent',
		'version' => '0.1.0',
		'title' => 'Bookster Single Agent',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'agent'
		),
		'icon' => 'admin-users',
		'description' => 'Container block for a single agent\'s booking page. Provides agent context to all inner blocks.',
		'attributes' => array(
			'agentId' => array(
				'type' => 'number',
				'default' => 0,
				'role' => 'content'
			)
		),
		'providesContext' => array(
			'bookster/agentId' => 'agentId'
		),
		'supports' => array(
			'html' => false,
			'align' => array(
				'wide',
				'full'
			),
			'anchor' => true,
			'spacing' => array(
				'padding' => true,
				'margin' => true,
				'__experimentalDefaultControls' => array(
					'padding' => false
				)
			)
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'render' => 'file:./render.php'
	),
	'single-service' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/single-service',
		'version' => '0.1.0',
		'title' => 'Bookster Single Service',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'service'
		),
		'icon' => 'dashicons-align-pull-left',
		'description' => 'Display a bookster single service.',
		'attributes' => array(
			'serviceId' => array(
				'type' => 'number',
				'role' => 'content'
			)
		),
		'providesContext' => array(
			'bookster/serviceId' => 'serviceId'
		),
		'supports' => array(
			'align' => array(
				'wide',
				'full'
			)
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js'
	),
	'social-links' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/social-links',
		'version' => '0.1.0',
		'title' => 'Social Links',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'social',
			'icons'
		),
		'icon' => 'share',
		'description' => 'Shows the social links of the agent around it.',
		'ancestor' => array(
			'bookster/agent-template',
			'bookster/single-agent'
		),
		'supports' => array(
			'align' => array(
				'left',
				'center',
				'right'
			),
			'anchor' => true,
			'spacing' => array(
				'margin' => true,
				'padding' => true
			)
		),
		'styles' => array(
			array(
				'name' => 'default',
				'label' => 'Default',
				'isDefault' => true
			),
			array(
				'name' => 'logos-only',
				'label' => 'Logos only'
			),
			array(
				'name' => 'pill-shape',
				'label' => 'Pill shape'
			)
		),
		'usesContext' => array(
			'bookster/agentId',
			'bookster/agent',
			'bookster/queryId',
			'bookster/recordKey'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'render' => 'file:./render.php'
	),
	'tags' => array(
		'$schema' => 'https://schemas.wp.org/trunk/block.json',
		'apiVersion' => 3,
		'name' => 'bookster/tags',
		'version' => '0.1.0',
		'title' => 'Tags',
		'category' => 'widgets',
		'keywords' => array(
			'bookster',
			'booking',
			'tags'
		),
		'icon' => 'tag',
		'description' => 'Shows the tags of the service or agent around it.',
		'ancestor' => array(
			'bookster/service-template',
			'bookster/single-service',
			'bookster/agent-template',
			'bookster/single-agent'
		),
		'attributes' => array(
			'maxItems' => array(
				'type' => 'number',
				'default' => 0
			),
			'separator' => array(
				'type' => 'string',
				'default' => ', '
			),
			'prefix' => array(
				'type' => 'string',
				'default' => ''
			),
			'suffix' => array(
				'type' => 'string',
				'default' => ''
			)
		),
		'supports' => array(
			'align' => array(
				'left',
				'center',
				'right',
				'wide',
				'full'
			),
			'anchor' => true,
			'color' => array(
				'text' => true,
				'background' => true,
				'gradients' => true,
				'link' => true,
				'__experimentalDefaultControls' => array(
					'background' => true,
					'text' => true
				)
			),
			'__experimentalBorder' => array(
				'color' => true,
				'radius' => true,
				'width' => true,
				'style' => true,
				'__experimentalSkipSerialization' => true,
				'__experimentalDefaultControls' => array(
					'color' => true,
					'radius' => true,
					'width' => true,
					'style' => true
				)
			),
			'spacing' => array(
				'margin' => true,
				'padding' => true,
				'__experimentalDefaultControls' => array(
					'margin' => false,
					'padding' => false
				)
			),
			'typography' => array(
				'fontSize' => true,
				'lineHeight' => true,
				'textAlign' => true,
				'textColumns' => true,
				'textIndent' => true,
				'__experimentalFontFamily' => true,
				'__experimentalTextDecoration' => true,
				'__experimentalFontStyle' => true,
				'__experimentalFontWeight' => true,
				'__experimentalLetterSpacing' => true,
				'__experimentalTextTransform' => true,
				'__experimentalWritingMode' => true,
				'fitText' => true,
				'__experimentalDefaultControls' => array(
					'fontSize' => true
				)
			)
		),
		'styles' => array(
			array(
				'name' => 'chip',
				'label' => 'Chip',
				'isDefault' => true
			),
			array(
				'name' => 'text',
				'label' => 'Text'
			)
		),
		'usesContext' => array(
			'bookster/serviceId',
			'bookster/service',
			'bookster/agentId',
			'bookster/agent',
			'bookster/queryId',
			'bookster/recordKey'
		),
		'example' => array(
			
		),
		'textdomain' => 'bookster',
		'editorScript' => 'file:./editor.js',
		'style' => array(
			'file:./style-editor.css'
		),
		'render' => 'file:./render.php'
	)
);
