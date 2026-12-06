import { createApp, type App } from "vue";
import { config, disableAutoUnmount, enableAutoUnmount } from "@vue/test-utils";
import { afterEach, beforeEach, vi } from "vitest";
import Panel from "@/panel/panel";
import Helpers from "@/helpers";
import html from "@/panel/html";
import Libraries from "@/libraries";
import dayjs from "@/libraries/dayjs";
import SafeHtml from "@/config/safeHtml";
import Translation from "@/panel/translation";

declare global {
	var app: App;
	var panel: Panel;
}

globalThis.app ??= createApp({});
config.global.plugins = [Helpers, Libraries, SafeHtml];

const translation = Translation();

globalThis.panel = {
	deprecated: vi.fn(),
	html,
	t: translation.translate.bind(translation),
	th: translation.translateHtml.bind(translation)
} as unknown as Panel;

config.global.mocks = {
	$h: (...args: Parameters<Panel["html"]>) => window.panel.html(...args),
	$t: (...args: Parameters<Panel["t"]>) => window.panel.t(...args),
	$th: (...args: Parameters<Panel["th"]>) => window.panel.th(...args)
};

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
