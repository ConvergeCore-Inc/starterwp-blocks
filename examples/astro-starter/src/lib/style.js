// Turns the design attributes every block can carry (colours, spacing, alignment) into a class list and inline
// style. WordPress does this at render time; a front end without WordPress has to do it from the attributes.
const preset = (v) => (typeof v === 'string' && v.startsWith('var:preset|') ? `var(--wp--preset--${v.slice(11).replace(/\|/g, '--')})` : v);

export function design(attrs = {}, base = []) {
	const cls = [...base];
	const css = [];
	const s = attrs.style || {};
	if (attrs.className) cls.push(attrs.className);
	if (attrs.align) cls.push(`align${attrs.align}`);
	if (attrs.backgroundColor) cls.push(`has-${attrs.backgroundColor}-background-color`, 'has-background');
	if (attrs.textColor) cls.push(`has-${attrs.textColor}-color`, 'has-text-color');
	if (attrs.fontSize) cls.push(`has-${attrs.fontSize}-font-size`);
	if (s.color?.background) { css.push(`background-color:${s.color.background}`); cls.push('has-background'); }
	if (s.color?.text) { css.push(`color:${s.color.text}`); cls.push('has-text-color'); }
	for (const kind of ['margin', 'padding']) {
		for (const [side, value] of Object.entries(s.spacing?.[kind] || {})) css.push(`${kind}-${side}:${preset(value)}`);
	}
	if (s.dimensions?.minHeight) css.push(`min-height:${s.dimensions.minHeight}`);
	if (s.typography?.fontSize) css.push(`font-size:${preset(s.typography.fontSize)}`);
	const align = s.typography?.textAlign || attrs.textAlign;
	if (align) cls.push(`has-text-align-${align}`);
	return { class: [...new Set(cls)].join(' ') || undefined, style: css.join(';') || undefined };
}

// Layout of a container block (Group, Columns, Buttons): the part WordPress generates CSS for on each request.
export function layout(attrs = {}) {
	const l = attrs.layout || {};
	const gap = attrs.style?.spacing?.blockGap;
	const css = [];
	const cls = [];
	if (l.type === 'flex') {
		cls.push('swp-flex');
		if (l.orientation === 'vertical') css.push('flex-direction:column');
		if (l.flexWrap === 'nowrap') css.push('flex-wrap:nowrap');
		if (l.justifyContent) css.push(`justify-content:${{ left: 'flex-start', right: 'flex-end', center: 'center', 'space-between': 'space-between' }[l.justifyContent] || l.justifyContent}`);
		if (l.verticalAlignment) css.push(`align-items:${{ top: 'flex-start', bottom: 'flex-end', center: 'center' }[l.verticalAlignment] || 'center'}`);
	} else if (l.type === 'grid') {
		cls.push('swp-grid');
		css.push(`grid-template-columns:repeat(${l.columnCount || 3}, minmax(0, 1fr))`);
	} else if (l.type === 'constrained') {
		cls.push('swp-constrained');
	}
	if (gap) css.push(`gap:${preset(typeof gap === 'string' ? gap : `${gap.top || '0'} ${gap.left || gap.top || '0'}`)}`);
	return { cls, css };
}
