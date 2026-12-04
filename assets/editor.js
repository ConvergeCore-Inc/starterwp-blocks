/* StarterWP Blocks — editor UI (no build step; uses WordPress globals). */
(function (wp) {
	'use strict';
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var c = wp.components;
	var ServerSideRender = wp.serverSideRender;
	var registerBlockType = wp.blocks.registerBlockType;

	function colorControl(label, value, onChange) {
		return el(c.BaseControl, { label: label, __nextHasNoMarginBottom: true },
			el(be.ColorPalette || c.ColorPalette, { value: value || undefined, onChange: function (v) { onChange(v || ''); }, clearable: true })
		);
	}

	/* ---------------------------------------------------------------- Content slider */
	registerBlockType('starterwp/content-slider', {
		edit: function (props) {
			var a = props.attributes, set = props.setAttributes;
			var slides = a.slides || [];
			function updateSlide(i, patch) {
				var next = slides.map(function (s, j) { return j === i ? Object.assign({}, s, patch) : s; });
				set({ slides: next });
			}
			function move(i, d) {
				var j = i + d; if (j < 0 || j >= slides.length) return;
				var next = slides.slice(); var t = next[i]; next[i] = next[j]; next[j] = t; set({ slides: next });
			}
			function remove(i) { set({ slides: slides.filter(function (_, j) { return j !== i; }) }); }
			function add(media) {
				set({ slides: slides.concat([{ id: media.id, url: media.url, alt: media.alt || '', title: '', text: '', link: '', textColor: '#ffffff', position: 'left' }]) });
			}

			var panels = slides.map(function (s, i) {
				return el(c.PanelBody, { key: i, title: (s.label || s.title || __('Slide', 'starterwp-blocks') + ' ' + (i + 1)).replace(/<[^>]+>/g, '').slice(0, 40), initialOpen: false },
					s.url ? el('img', { src: s.url, alt: '', style: { width: '100%', height: 'auto', marginBottom: '8px' } }) : null,
					el(be.MediaUploadCheck, null, el(be.MediaUpload, {
						onSelect: function (m) { updateSlide(i, { id: m.id, url: m.url, alt: m.alt || '' }); },
						allowedTypes: ['image'], value: s.id,
						render: function (o) { return el(c.Button, { variant: 'secondary', onClick: o.open }, __('Replace image', 'starterwp-blocks')); }
					})),
					el(c.TextareaControl, { label: __('Title', 'starterwp-blocks'), value: s.title || '', onChange: function (v) { updateSlide(i, { title: v }); } }),
					el(c.TextareaControl, { label: __('Text', 'starterwp-blocks'), value: s.text || '', onChange: function (v) { updateSlide(i, { text: v }); } }),
					el(c.TextControl, { label: __('Link (whole slide)', 'starterwp-blocks'), value: s.link || '', type: 'url', onChange: function (v) { updateSlide(i, { link: v }); } }),
					el(c.SelectControl, { label: __('Text position', 'starterwp-blocks'), value: s.position || 'left', options: [{ label: 'Left', value: 'left' }, { label: 'Center', value: 'center' }, { label: 'Right', value: 'right' }], onChange: function (v) { updateSlide(i, { position: v }); } }),
					colorControl(__('Text color', 'starterwp-blocks'), s.textColor, function (v) { updateSlide(i, { textColor: v }); }),
					el(c.Flex, null,
						el(c.Button, { size: 'small', variant: 'tertiary', disabled: i === 0, onClick: function () { move(i, -1); } }, __('Move up', 'starterwp-blocks')),
						el(c.Button, { size: 'small', variant: 'tertiary', disabled: i === slides.length - 1, onClick: function () { move(i, 1); } }, __('Move down', 'starterwp-blocks')),
						el(c.Button, { size: 'small', variant: 'tertiary', isDestructive: true, onClick: function () { remove(i); } }, __('Remove', 'starterwp-blocks'))
					)
				);
			});

			return el(Fragment, null,
				el(be.InspectorControls, null,
					el(c.PanelBody, { title: __('Slider settings', 'starterwp-blocks') },
						el(c.RangeControl, { label: __('Height (px)', 'starterwp-blocks'), min: 200, max: 1200, value: a.height, onChange: function (v) { set({ height: v }); } }),
						el(c.ToggleControl, { label: __('Autoplay', 'starterwp-blocks'), checked: a.autoplay, onChange: function (v) { set({ autoplay: v }); }, __nextHasNoMarginBottom: true }),
						el(c.RangeControl, { label: __('Seconds per slide', 'starterwp-blocks'), min: 1, max: 20, step: 0.5, value: a.delay, onChange: function (v) { set({ delay: v }); } }),
						el(c.SelectControl, { label: __('Transition', 'starterwp-blocks'), value: a.transition, options: [{ label: 'Slide', value: 'slide' }, { label: 'Fade', value: 'fade' }], onChange: function (v) { set({ transition: v }); } }),
						el(c.ToggleControl, { label: __('Arrows', 'starterwp-blocks'), checked: a.arrows, onChange: function (v) { set({ arrows: v }); }, __nextHasNoMarginBottom: true }),
						el(c.ToggleControl, { label: __('Dots', 'starterwp-blocks'), checked: a.dots, onChange: function (v) { set({ dots: v }); }, __nextHasNoMarginBottom: true }),
						el(c.ToggleControl, { label: __('Loop', 'starterwp-blocks'), checked: a.loop, onChange: function (v) { set({ loop: v }); }, __nextHasNoMarginBottom: true }),
						el(c.RangeControl, { label: __('Dark overlay (%)', 'starterwp-blocks'), min: 0, max: 90, step: 5, value: a.overlayOpacity, onChange: function (v) { set({ overlayOpacity: v }); } })
					),
					el(c.PanelBody, { title: __('Slides', 'starterwp-blocks') + ' (' + slides.length + ')' },
						el(be.MediaUploadCheck, null, el(be.MediaUpload, {
							onSelect: add, allowedTypes: ['image'],
							render: function (o) { return el(c.Button, { variant: 'primary', onClick: o.open }, __('Add slide', 'starterwp-blocks')); }
						}))
					),
					panels
				),
				el('div', be.useBlockProps(),
					slides.length
						// The preview is inert: each slide is a link, and a click would otherwise load
						// that page inside the editor canvas and break the editor.
						? el(c.Disabled, null, el(ServerSideRender, { block: 'starterwp/content-slider', attributes: Object.assign({}, a, { autoplay: false }) }))
						: el(c.Placeholder, { icon: 'slides', label: __('Content Slider', 'starterwp-blocks'), instructions: __('Add slides from the block settings.', 'starterwp-blocks') },
							el(be.MediaUploadCheck, null, el(be.MediaUpload, { onSelect: add, allowedTypes: ['image'], render: function (o) { return el(c.Button, { variant: 'primary', onClick: o.open }, __('Add first slide', 'starterwp-blocks')); } })))
				)
			);
		},
		save: function () { return null; }
	});

	/* ---------------------------------------------------------------- Icon */
	registerBlockType('starterwp/icon', {
		edit: function (props) {
			var a = props.attributes, set = props.setAttributes;
			var size = a.size || 32;
			var glyphStyle = {
				display: 'inline-flex', alignItems: 'center', justifyContent: 'center', lineHeight: 0,
				color: a.color || 'currentColor', background: a.background || 'transparent',
				width: a.background ? size * 2 : size, height: a.background ? size * 2 : size,
				borderRadius: a.shape === 'circle' ? '50%' : (a.shape === 'square' ? '4px' : 0)
			};
			var svg = (a.svg || '').replace(/<svg\b/, '<svg width="' + size + '" height="' + size + '" fill="currentColor"');
			return el(Fragment, null,
				el(be.BlockControls, null,
					el(be.AlignmentToolbar || be.AlignmentControl, { value: a.justify, onChange: function (v) { set({ justify: v || 'left' }); } })
				),
				el(be.InspectorControls, null,
					el(c.PanelBody, { title: __('Icon', 'starterwp-blocks') },
						el(c.TextareaControl, { label: __('SVG markup', 'starterwp-blocks'), help: __('Paste an <svg> icon.', 'starterwp-blocks'), value: a.svg, onChange: function (v) { set({ svg: v }); } }),
						el(c.RangeControl, { label: __('Size (px)', 'starterwp-blocks'), min: 8, max: 200, value: size, onChange: function (v) { set({ size: v }); } }),
						el(c.SelectControl, { label: __('Background shape', 'starterwp-blocks'), value: a.shape, options: [{ label: 'None', value: 'none' }, { label: 'Circle', value: 'circle' }, { label: 'Rounded square', value: 'square' }], onChange: function (v) { set({ shape: v }); } }),
						colorControl(__('Icon color', 'starterwp-blocks'), a.color, function (v) { set({ color: v }); }),
						colorControl(__('Background color', 'starterwp-blocks'), a.background, function (v) { set({ background: v }); }),
						el(c.TextControl, { label: __('Link', 'starterwp-blocks'), value: a.url, type: 'url', onChange: function (v) { set({ url: v }); } }),
						el(c.ToggleControl, { label: __('Open in new tab', 'starterwp-blocks'), checked: a.newTab, onChange: function (v) { set({ newTab: v }); }, __nextHasNoMarginBottom: true }),
						el(c.TextControl, { label: __('Accessible label', 'starterwp-blocks'), help: __('Leave empty if the icon is decorative.', 'starterwp-blocks'), value: a.label, onChange: function (v) { set({ label: v }); } })
					)
				),
				el('div', be.useBlockProps({ style: { display: 'flex', justifyContent: a.justify === 'center' ? 'center' : (a.justify === 'right' ? 'flex-end' : 'flex-start') } }),
					a.svg
						? el('span', { style: glyphStyle, dangerouslySetInnerHTML: { __html: svg } })
						: el(c.Placeholder, { icon: 'star-filled', label: __('Icon', 'starterwp-blocks'), instructions: __('Paste SVG markup in the block settings.', 'starterwp-blocks') })
				)
			);
		},
		save: function () { return null; }
	});

	/* ---------------------------------------------------------------- Copyright line */
	registerBlockType('starterwp/copyright', {
		edit: function (props) {
			var a = props.attributes;
			var text = (a.format || '').replace('{year}', String(new Date().getFullYear())).replace('{site}', (window.swpSiteName || 'Site name'));
			return el(Fragment, null,
				el(be.InspectorControls, null,
					el(c.PanelBody, { title: __('Copyright text', 'starterwp-blocks') },
						el(c.TextControl, { label: __('Text', 'starterwp-blocks'), help: __('{year} becomes the current year, {site} the site title.', 'starterwp-blocks'), value: a.format, onChange: function (v) { props.setAttributes({ format: v }); } })
					)
				),
				el('p', be.useBlockProps({ className: 'swp-copyright' }), text)
			);
		},
		save: function () { return null; }
	});

	/* ---------------------------------------------------------------- Mega menu */

	// The menu and its items hold other blocks, so they are edited in place: the bar is a row of items, and the
	// selected item shows its panel underneath, where any blocks can be added.
	function settingsFor(name, props, skip) {
		var defs = (wp.blocks.getBlockType(name) || {}).attributes || {};
		return Object.keys(defs).filter(function (key) { return ['lock', 'metadata', 'className', 'style', 'align', 'anchor'].concat(skip || []).indexOf(key) === -1; }).map(function (key) {
			return fieldFor(key, defs[key], props.attributes[key], function (v) { var next = {}; next[key] = v; props.setAttributes(next); });
		});
	}
	registerBlockType('starterwp/menu', {
		edit: function (props) {
			var a = props.attributes;
			var style = {
				'--swp-menu-color': a.textColor || undefined, '--swp-menu-active-color': a.activeTextColor || undefined, '--swp-menu-active-background': a.activeBackground || undefined,
				'--swp-menu-background': a.barBackground || undefined, '--swp-menu-font-size': a.fontSize || undefined, '--swp-menu-font-weight': a.fontWeight || undefined,
				'--swp-menu-transform': a.uppercase ? 'uppercase' : undefined, '--swp-menu-panel-background': a.panelBackground || undefined, '--swp-menu-panel-color': a.panelTextColor || undefined,
				'--swp-menu-panel-border': a.panelBorder || undefined, '--swp-menu-panel-radius': a.panelRadius || undefined, '--swp-menu-panel-padding': a.panelPadding || undefined, '--swp-menu-accent': a.accentColor || undefined
			};
			var blockProps = be.useBlockProps({ className: 'swp-menu is-js is-justify-' + (a.justify || 'left'), style: style });
			var inner = be.useInnerBlocksProps({ className: 'swp-menu__list' }, {
				allowedBlocks: ['starterwp/menu-item'], orientation: 'horizontal',
				template: [['starterwp/menu-item', { label: __('Menu item', 'starterwp-blocks') }]],
				renderAppender: be.InnerBlocks.ButtonBlockAppender
			});
			return el(Fragment, null,
				el(be.InspectorControls, null, el(c.PanelBody, { title: __('Menu settings', 'starterwp-blocks') }, settingsFor('starterwp/menu', props))),
				el('nav', blockProps, el('ul', inner))
			);
		},
		save: function () { return el(be.InnerBlocks.Content); }
	});
	registerBlockType('starterwp/menu-item', {
		edit: function (props) {
			var a = props.attributes;
			var open = wp.data.useSelect(function (select) {
				return props.isSelected || select('core/block-editor').hasSelectedInnerBlock(props.clientId, true);
			}, [props.isSelected, props.clientId]);
			var blockProps = be.useBlockProps({ className: 'swp-menu__item has-panel' + (open ? ' is-open' : '') });
			var inner = be.useInnerBlocksProps({ className: 'swp-menu__panel' }, { templateLock: false, renderAppender: be.InnerBlocks.ButtonBlockAppender });
			return el(Fragment, null,
				el(be.InspectorControls, null, el(c.PanelBody, { title: __('Menu item', 'starterwp-blocks') },
					el(c.TextControl, { label: __('Label', 'starterwp-blocks'), value: a.label || '', onChange: function (v) { props.setAttributes({ label: v }); }, __nextHasNoMarginBottom: true }),
					el(c.TextControl, { label: __('Link', 'starterwp-blocks'), help: __('Leave empty for an item that only opens its panel.', 'starterwp-blocks'), type: 'url', value: a.url || '', onChange: function (v) { props.setAttributes({ url: v }); }, __nextHasNoMarginBottom: true }),
					el(c.ToggleControl, { label: __('Open in new tab', 'starterwp-blocks'), checked: !!a.newTab, onChange: function (v) { props.setAttributes({ newTab: v }); }, __nextHasNoMarginBottom: true }),
					el('p', null, __('Blocks placed inside this item become its panel. Select the item to see it.', 'starterwp-blocks'))
				)),
				el('li', blockProps,
					el('span', { className: 'swp-menu__link' }, a.label || __('Menu item', 'starterwp-blocks')),
					open ? el('div', inner) : null
				)
			);
		},
		save: function () { return el(be.InnerBlocks.Content); }
	});

	/* ---------------------------------------------------------------- Slideshow background and carousel */

	// Both hold other blocks, which are edited in place. The slideshow shows its first image behind them; the
	// carousel lists its slides one under the other so each can be edited.
	registerBlockType('starterwp/slideshow', {
		edit: function (props) {
			var a = props.attributes, images = a.images || [];
			var blockProps = be.useBlockProps({ className: 'swp-slideshow', style: { minHeight: a.minHeight || undefined } });
			var inner = be.useInnerBlocksProps({ className: 'swp-slideshow__content' }, { template: [['core/group', { layout: { type: 'constrained' } }, [['core/heading', {}]]]] });
			var pick = el(be.MediaUploadCheck, null, el(be.MediaUpload, {
				multiple: true, gallery: true, allowedTypes: ['image'], value: images.map(function (i) { return i.id; }),
				onSelect: function (media) { props.setAttributes({ images: media.map(function (m) { return { id: m.id, url: m.url }; }) }); },
				render: function (o) { return el(c.Button, { variant: 'secondary', onClick: o.open }, images.length ? __('Change images', 'starterwp-blocks') + ' (' + images.length + ')' : __('Choose images', 'starterwp-blocks')); }
			}));
			return el(Fragment, null,
				el(be.InspectorControls, null, el(c.PanelBody, { title: __('Slideshow', 'starterwp-blocks') }, pick, settingsFor('starterwp/slideshow', props, ['images']))),
				el('div', blockProps,
					el('div', { className: 'swp-slideshow__slides' }, images.length ? el('img', { className: 'swp-slideshow__slide is-active', src: images[0].url, alt: '' }) : null),
					a.overlayColor && a.overlayOpacity ? el('span', { className: 'swp-slideshow__overlay', style: { backgroundColor: a.overlayColor, opacity: a.overlayOpacity / 100 } }) : null,
					el('div', inner)
				)
			);
		},
		save: function () { return el(be.InnerBlocks.Content); }
	});
	registerBlockType('starterwp/carousel', {
		edit: function (props) {
			var blockProps = be.useBlockProps({ className: 'swp-carousel' });
			var inner = be.useInnerBlocksProps({ className: 'swp-carousel__track' }, { template: [['core/quote', {}], ['core/quote', {}]] });
			return el(Fragment, null,
				el(be.InspectorControls, null, el(c.PanelBody, { title: __('Carousel', 'starterwp-blocks') },
					el('p', null, __('Each block directly inside is one slide. They are listed here so each can be edited; visitors see one at a time.', 'starterwp-blocks')),
					settingsFor('starterwp/carousel', props))),
				el('div', blockProps, el('div', inner))
			);
		},
		save: function () { return el(be.InnerBlocks.Content); }
	});

	/* ---------------------------------------------------------------- Blocks with a generated editor */

	// Every block listed in window.swpGenericBlocks gets a live server-rendered preview and a settings panel built
	// from the attribute types in its block.json: text, number, on/off, a choice from a list, a list of lines, or a
	// list of items with their own fields.
	function labelFor(name) {
		return name.replace(/([A-Z])/g, ' $1').replace(/^./, function (ch) { return ch.toUpperCase(); });
	}
	function fieldFor(name, def, value, onChange) {
		var label = labelFor(name);
		if (def.enum) {
			return el(c.SelectControl, { key: name, label: label, value: value, options: def.enum.map(function (v) { return { label: String(v), value: v }; }),
				onChange: function (v) { onChange(def.type === 'number' ? Number(v) : v); }, __nextHasNoMarginBottom: true });
		}
		if (def.type === 'boolean') {
			return el(c.ToggleControl, { key: name, label: label, checked: !!value, onChange: onChange, __nextHasNoMarginBottom: true });
		}
		if (def.type === 'number') {
			return el(c.TextControl, { key: name, label: label, type: 'number', value: value === undefined || value === null ? '' : value,
				onChange: function (v) { onChange(v === '' ? 0 : Number(v)); }, __nextHasNoMarginBottom: true });
		}
		if (def.type === 'array' && def.items && def.items.type === 'string') {
			return el(c.TextareaControl, { key: name, label: label, help: __('One per line.', 'starterwp-blocks'), value: (value || []).join('\n'),
				onChange: function (v) { onChange(v.split('\n').map(function (line) { return line.trim(); }).filter(Boolean)); }, __nextHasNoMarginBottom: true });
		}
		if (def.type === 'array' && def.items && def.items.properties) {
			var items = value || [];
			return el(c.BaseControl, { key: name, label: label, id: 'swp-' + name, __nextHasNoMarginBottom: true },
				items.map(function (item, index) {
					return el('div', { key: index, style: { border: '1px solid #ddd', padding: '8px', margin: '8px 0' } },
						Object.keys(def.items.properties).map(function (prop) {
							return fieldFor(prop, def.items.properties[prop], item[prop], function (v) {
								var next = items.slice(); next[index] = Object.assign({}, item); next[index][prop] = v; onChange(next);
							});
						}),
						el(c.Button, { variant: 'link', isDestructive: true, onClick: function () { onChange(items.filter(function (_, i) { return i !== index; })); } }, __('Remove', 'starterwp-blocks'))
					);
				}),
				el(c.Button, { variant: 'secondary', onClick: function () { onChange(items.concat([{}])); } }, __('Add item', 'starterwp-blocks'))
			);
		}
		var long = /text|content|description|address/i.test(name) && !/button|alt|label/i.test(name);
		return el(long ? c.TextareaControl : c.TextControl, { key: name, label: label, value: value || '', onChange: onChange, __nextHasNoMarginBottom: true });
	}
	(window.swpGenericBlocks || []).forEach(function (meta) {
		registerBlockType(meta.name, {
			edit: function (props) {
				var names = Object.keys(meta.attributes);
				return el(Fragment, null,
					el(be.InspectorControls, null,
						el(c.PanelBody, { title: __('Settings', 'starterwp-blocks') }, names.map(function (name) {
							return fieldFor(name, meta.attributes[name], props.attributes[name], function (v) { var next = {}; next[name] = v; props.setAttributes(next); });
						}))
					),
					el('div', be.useBlockProps(), el(c.Disabled, null, el(ServerSideRender, { block: meta.name, attributes: props.attributes,
						EmptyResponsePlaceholder: function () { return el(c.Placeholder, { label: meta.name.replace('starterwp/', ''), instructions: __('Fill in the block settings in the sidebar.', 'starterwp-blocks') }); } })))
				);
			},
			save: function () { return null; }
		});
	});
})(window.wp);
