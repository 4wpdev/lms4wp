/**
 * Editor side of LMS4WP course blocks: server-side rendered preview.
 * No build step (vanilla, WP globals).
 */
( function ( wp ) {
	const { registerBlockType, getBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { useBlockProps, InspectorControls } = wp.blockEditor;
	const { PanelBody, TextControl, TextareaControl, ToggleControl } = wp.components;
	const ServerSideRender = wp.serverSideRender;

	const names = [
		'lms4wp/course-meta',
		'lms4wp/course-media',
		'lms4wp/course-join',
		'lms4wp/course-outline',
		'lms4wp/course-path',
		'lms4wp/quiz',
		'lms4wp/practice',
		'lms4wp/course-author',
		'lms4wp/course-stack',
		'lms4wp/lesson-context',
		'lms4wp/lesson-nav',
		'lms4wp/lesson-terminal',
		'lms4wp/lesson-ide',
		'lms4wp/lesson-complete',
		'lms4wp/module-context',
		'lms4wp/module-lessons',
		'lms4wp/module-media',
		'lms4wp/lesson-media',
	];

	names.forEach( function ( name ) {
		const settings = getBlockType( name ) || {};

		registerBlockType( name, {
			title: settings.title || name,
			category: 'widgets',
			icon: 'welcome-learn-more',
			apiVersion: 3,
			usesContext: [ 'postId', 'postType' ],
			edit: function ( props ) {
				const blockProps = useBlockProps();
				const controls =
					name === 'lms4wp/course-outline'
						? el(
								InspectorControls,
								null,
								el(
									PanelBody,
									{ title: 'Outline' },
									el( TextControl, {
										label: 'Heading',
										value: props.attributes.heading || '',
										onChange: function ( value ) {
											props.setAttributes( { heading: value } );
										},
									} ),
									el( ToggleControl, {
										label: 'Compact (sidebar)',
										checked: !! props.attributes.compact,
										onChange: function ( value ) {
											props.setAttributes( { compact: value } );
										},
									} )
								)
						  )
						: name === 'lms4wp/quiz'
						? el(
								InspectorControls,
								null,
								el(
									PanelBody,
									{ title: 'Quiz' },
									el( TextareaControl, {
										label: 'Questions',
										help: '? question / + right answer / - wrong answer / > explanation. Source of truth: the lesson .md (re-import overwrites).',
										value: props.attributes.spec || '',
										rows: 16,
										onChange: function ( value ) {
											props.setAttributes( { spec: value } );
										},
									} )
								)
						  )
						: name === 'lms4wp/course-path'
						? el(
								InspectorControls,
								null,
								el(
									PanelBody,
									{ title: 'Course path' },
									el( TextareaControl, {
										label: 'Spec',
										help: 'from: / to: / stage: Title | note / - module-key | keywords | outcome. Source of truth: course-structure.md (re-import overwrites).',
										value: props.attributes.spec || '',
										rows: 16,
										onChange: function ( value ) {
											props.setAttributes( { spec: value } );
										},
									} )
								)
						  )
						: null;

				return el(
					Fragment,
					null,
					controls,
					el(
						'div',
						blockProps,
						el( ServerSideRender, {
							block: name,
							attributes: props.attributes,
							urlQueryArgs: props.context.postId ? { post_id: props.context.postId } : {},
						} )
					)
				);
			},
			save: function () {
				return null;
			},
		} );
	} );
} )( window.wp );
