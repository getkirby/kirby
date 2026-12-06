import { createApp, type App } from "vue";
import { config, disableAutoUnmount, enableAutoUnmount } from "@vue/test-utils";
import { afterEach, beforeEach, vi } from "vitest";
import I18n from "@/config/i18n";
import SafeHtml from "@/config/safeHtml";
import Helpers from "@/helpers";
import Libraries from "@/libraries";
import dayjs from "@/libraries/dayjs";
import preserveDataAttrs from "@/mixins/preserveDataAttrs";
import preserveListeners from "@/mixins/preserveListeners";
import Legacy from "@/panel/legacy";
import Panel from "@/panel/panel";

declare global {
	var app: App;
	var panel: Panel;
}

globalThis.app ??= createApp({});

/**
 * Mounts components with the app's plugins and
 * mixins (see `src/index.ts`) and a fresh Panel for each test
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

beforeEach(() => {
	Panel.create(app);
});

/**
 * The panel's `k-*` UI components are globally registered
 * in the real app but  not in unit tests. Instead of registering
 * or stubbing every one of them, we let Vue render any unresolved
 * `k-*` component as its literal tag (preserving the attributes and
 * slots the component tests assert against) and silence the resulting
 * "Failed to resolve component" warnings. All other Vue warnings are
 * kept so real problems stay visible.
 */
config.global.config.warnHandler = (msg, instance, trace) => {
	if (msg.includes("Failed to resolve component: k-")) {
		return;
	}

	console.warn(msg + trace);
};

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
