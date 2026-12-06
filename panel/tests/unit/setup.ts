import { createApp, type App } from "vue";
import { config, disableAutoUnmount, enableAutoUnmount } from "@vue/test-utils";
import { afterEach, beforeEach, expect, vi } from "vitest";
import * as components from "@/components/index";
import I18n from "@/config/i18n";
import SafeHtml from "@/config/safeHtml";
import Helpers from "@/helpers";
import Libraries from "@/libraries";
import dayjs from "@/libraries/dayjs";
import preserveDataAttrs from "@/mixins/preserveDataAttrs";
import preserveListeners from "@/mixins/preserveListeners";
import Legacy from "@/panel/legacy";
import Panel from "@/panel/panel";
import { stub } from "./stubs";

declare global {
	var app: App;
	var panel: Panel;
}

globalThis.app ??= createApp({});

// read once, as every read of the module namespace runs its getters
const registry = Object.entries(components);

/**
 * Mounts components with the app's components, plugins and
 * mixins (see `src/index.ts`) and a fresh Panel for each test.
 * Stubs keep the props and events of the real component.
 */
config.global.mixins = [
	preserveDataAttrs,
	preserveListeners,
	{
		mounted() {
			// VTU's root shares its element with the mounted component
			if (this.$options.name !== "VTU_ROOT") {
				this.$el.__vue__ = this;
			}
		}
	}
];
config.global.plugins = [
	{
		// like `@/config/components`, which can't be installed
		// per mount, as it defines custom elements for the window
		install(app: App) {
			for (const [name, component] of registry) {
				app.component(name, component);
			}
		}
	},
	{
		install(app: App) {
			window.panel.app = app;
			app.config.globalProperties.$panel = window.panel;
		}
	},
	Helpers,
	Libraries,
	I18n,
	SafeHtml,
	Legacy
];
config.global.renderStubDefaultSlot = true;
config.plugins.createStubs = ({ name, component }) => stub(component, name);

/**
 * The test's Panel is created on first use,
 * as most tests outside of components don't need one
 */
let current: Panel | undefined;

Object.defineProperty(globalThis, "panel", {
	configurable: true,
	get() {
		current ??= Panel.create(app);
		return current;
	},
	set(value: Panel) {
		current = value;
	}
});

beforeEach(() => {
	current = undefined;
});

/**
 * Vue logs every warning with `console.warn`; its `warnHandler`
 * would only get the ones raised while Vue runs a component,
 * not those of a method a test calls
 */
beforeEach(() => {
	vi.spyOn(console, "warn");
});

// any Vue warning, e.g. an invalid prop, fails the test
afterEach(() => {
	const warnings = vi
		.mocked(console.warn)
		.mock.calls.map(([message]) => String(message))
		.filter((message) => message.startsWith("[Vue warn]"));

	expect(warnings, "Vue warnings").toStrictEqual([]);
});

/**
 * Prevent real HTTP requests during tests.
 * Individual tests that need specific fetch behavior can
 * override this with vi.spyOn or vi.stubGlobal.
 * Stubbed before each test, as `unstubGlobals` restores all globals.
 */
beforeEach(() => {
	vi.stubGlobal(
		"fetch",
		vi
			.fn()
			.mockRejectedValue(new Error("No server available in test environment"))
	);

	// happy-dom sends beacons with its own fetch,
	// e.g. the unlock request of an unmounted model view
	vi.spyOn(navigator, "sendBeacon").mockReturnValue(true);
});

// the next test file collects its tests before the restore
// of the first test, so stubbed globals must not outlast a test;
// registered first, so that it runs after the unmount
afterEach(() => {
	vi.unstubAllGlobals();
});

// mounted components must not keep reacting (listeners,
// observers, timers) in later tests; VTU allows enabling
// it only once per module scope, which test files share
disableAutoUnmount();
enableAutoUnmount(afterEach);

/**
 * Tests share one document and module scope per worker
 * (`isolate: false`), so neither markup nor the interface
 * language must leak into the next test.
 */
afterEach(() => {
	document.body.innerHTML = "";
	document.body.dir = "";
	document.documentElement.lang = "";
	dayjs.locale("en");
});
