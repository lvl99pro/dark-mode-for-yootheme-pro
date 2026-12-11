/*
 * Dark Mode: "Settings > Dark Mode" panel in the YOOtheme customizer (field type `darkmode-capture`).
 * Loaded as a module after YOOtheme's customizer script, which exposes the field registry
 * (window.$fields), the HTTP client (window.yootheme.http: route + CSRF header) and its stores
 * (window.yootheme.store). Vue 2.7 runtime only (no template compiler), hence render functions.
 *
 * Capture = the style being edited, compiled and minified by YOOtheme's own Styler store (the same
 * LTR + RTL sheets the customizer posts when it saves), sent to the route `darkmode/capture`.
 * Nothing is saved as the site's style.
 *
 * Generate = the opposite scheme computed on the server from the saved main style (route
 * `darkmode/generate`): no second style needed.
 */

const registry = window.$fields;
const { http, store } = window.yootheme ?? {};
const initial = window.darkmodeCustomizer ?? {};

function errorMessage(error) {
    return error?.json?.message ?? error?.message ?? String(error);
}

/** Base64 of a UTF-8 string, in chunks (the sheets are a few hundred KB). */
function base64(text) {
    const bytes = new TextEncoder().encode(text);
    let binary = '';
    for (let i = 0; i < bytes.length; i += 0x8000) {
        binary += String.fromCharCode(...bytes.subarray(i, i + 0x8000));
    }
    return btoa(binary);
}

function styler() {
    try {
        return store?.defineStore?.('Styler')();
    } catch {
        return null;
    }
}

if (!registry || !http) {
    console.warn('[darkmode] YOOtheme customizer API not found; Dark Mode panel not registered.');
} else {
    registry.FieldDarkmodeCapture = {
        extends: registry.FieldText?.extends,
        // Names avoid the base field API (label, value, update, …).
        data: () => ({
            captured: initial.state ?? null,
            mainScheme: initial.state?.base ?? 'light',
            busy: false,
            error: '',
            justCaptured: false,
            justGenerated: false,
        }),
        methods: {
            styleName(s) {
                const id = s.style?.id ?? '';
                return (Array.isArray(s.styles) && s.styles.find((item) => item.id === id)?.name) || id;
            },
            async captureStyle() {
                const s = styler();
                this.error = '';
                this.justCaptured = false;
                this.justGenerated = false;

                if (!s) {
                    // The Styler store is internal to YOOtheme: a future version may rename it.
                    this.error = this.$t('This YOOtheme version does not expose its style compiler. Capture from the Dark Mode admin page instead.');
                    return;
                }
                if (!s.style?.id) {
                    this.error = this.$t('Open the Style section once, so the customizer loads the style.');
                    return;
                }
                if (s.style.errors?.length) {
                    this.error = this.$t('The style has errors. Fix them in the Style section first.');
                    return;
                }

                this.busy = true;
                try {
                    const { css, rtl } = await s.style.minify();
                    const files = new Blob([base64(JSON.stringify({ css, rtl }))], { type: 'text/plain' });
                    const { state } = await http('darkmode/capture')
                        .formData({ files, base: this.mainScheme, style: this.styleName(s) })
                        .post()
                        .json();
                    this.captured = state;
                    this.justCaptured = true;
                } catch (e) {
                    this.error = errorMessage(e);
                } finally {
                    this.busy = false;
                }
            },
            async generateScheme() {
                this.error = '';
                this.justCaptured = false;
                this.justGenerated = false;
                this.busy = true;
                try {
                    const { state } = await http('darkmode/generate').post().json();
                    this.captured = state;
                    this.mainScheme = state.base;
                    this.justGenerated = true;
                } catch (e) {
                    this.error = errorMessage(e);
                } finally {
                    this.busy = false;
                }
            },
            radio(h, value, text) {
                return h('label', { class: 'uk-margin-small-right' }, [
                    h('input', {
                        class: 'uk-radio uk-margin-xsmall-right',
                        attrs: { type: 'radio', name: 'darkmode-main-scheme', value, 'data-darkmode-main': value },
                        domProps: { checked: this.mainScheme === value },
                        on: { change: () => (this.mainScheme = value) },
                    }),
                    text,
                ]);
            },
        },
        render(h) {
            const alt = this.mainScheme === 'light' ? this.$t('dark') : this.$t('light');
            const children = [
                h('p', { class: 'uk-text-muted uk-margin-small' }, this.$t(
                    'Pick the style for the %alt% scheme in the Style section (you can edit it), then come back and capture it. Nothing is saved as your site style.',
                    { alt },
                )),
                h('div', { class: 'uk-margin-small' }, [
                    h('div', { class: 'uk-text-small uk-margin-xsmall' }, this.$t('Your main (saved) style is')),
                    this.radio(h, 'light', this.$t('Light')),
                    this.radio(h, 'dark', this.$t('Dark')),
                ]),
                h(
                    'button',
                    {
                        class: 'uk-button uk-button-primary uk-width-1-1',
                        attrs: { type: 'button', disabled: this.busy, 'data-darkmode-capture': '' },
                        on: { click: () => this.captureStyle() },
                    },
                    this.busy ? this.$t('Working…') : this.$t('Capture current style as %alt% scheme', { alt }),
                ),
                h('p', { class: 'uk-text-muted uk-margin-small' }, this.$t(
                    'No second style? Generate the opposite scheme from your saved main style: every colour keeps its contrast on the opposite background.',
                )),
                h(
                    'button',
                    {
                        class: 'uk-button uk-button-default uk-width-1-1',
                        attrs: { type: 'button', disabled: this.busy, 'data-darkmode-generate': '' },
                        on: { click: () => this.generateScheme() },
                    },
                    this.captured?.generated ? this.$t('Generate again') : this.$t('Generate automatically'),
                ),
            ];

            if (this.error) {
                children.push(h('p', { class: 'uk-text-danger uk-margin-small', attrs: { 'data-darkmode-error': '' } }, this.error));
            }

            if (this.justCaptured) {
                children.push(
                    h('div', { class: 'uk-alert uk-alert-success uk-margin-small', attrs: { 'data-darkmode-done': '' } }, [
                        h('p', { class: 'uk-margin-remove' }, this.$t(
                            'Captured. Now pick your main style again in the Style section, or leave the customizer without saving.',
                        )),
                    ]),
                );
            }

            if (this.justGenerated) {
                children.push(
                    h('div', { class: 'uk-alert uk-alert-success uk-margin-small', attrs: { 'data-darkmode-done': '' } }, [
                        h('p', { class: 'uk-margin-remove' }, this.$t(
                            'Generated from your saved main style. Check it on the site; capture a designed style any time to replace it.',
                        )),
                    ]),
                );
            }

            if (this.captured?.generated) {
                children.push(h('p', { class: 'uk-text-meta uk-margin-small', attrs: { 'data-darkmode-status': '' } }, this.$t(
                    'Current %scheme% scheme: generated automatically, %date%.',
                    {
                        scheme: this.captured.base === 'light' ? this.$t('dark') : this.$t('light'),
                        date: new Date(this.captured.capturedAt).toLocaleString(),
                    },
                )));
            } else if (this.captured) {
                children.push(h('p', { class: 'uk-text-meta uk-margin-small', attrs: { 'data-darkmode-status': '' } }, this.$t(
                    'Current %scheme% scheme: %style%, captured %date%.',
                    {
                        scheme: this.captured.base === 'light' ? this.$t('dark') : this.$t('light'),
                        style: this.captured.style || '—',
                        date: new Date(this.captured.capturedAt).toLocaleString(),
                    },
                )));
            }

            return h('div', children);
        },
    };
}
