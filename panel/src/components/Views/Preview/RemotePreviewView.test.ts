import { afterEach, beforeEach, describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import PreviewBrowser from "./PreviewBrowser.vue";
import RemotePreviewView from "./RemotePreviewView.vue";

function mount(props = {}) {
	// its own page keeps the channel away from other view tests
	return vueMount(RemotePreviewView, {
		props: {
			api: "pages/notes",
			id: "notes",
			lock: { isLocked: false, user: {} },
			mode: "form",
			src: {},
			...props
		},
		global: {
			stubs: {
				"k-preview-browser": true
			}
		}
	});
}

describe("k-remote-preview-view", () => {
	// $el
	describe("element", () => {
		afterEach(() => {
			localStorage.removeItem("kirby$preview$size");
		});

		it("passes the selected size to the browser", () => {
			localStorage.setItem("kirby$preview$size", "large");
			const wrapper = mount();

			expect(wrapper.findComponent(PreviewBrowser).props("size")).toMatchObject(
				{
					icon: "display",
					width: "1440px"
				}
			);
		});
	});

	// computed
	describe("viewport computed", () => {
		afterEach(() => {
			localStorage.removeItem("kirby$preview$size");
		});

		it("passes the size below 60rem too", () => {
			localStorage.setItem("kirby$preview$size", "large");
			window.panel.isNarrow = true;
			const wrapper = mount();

			expect(wrapper.findComponent(PreviewBrowser).props("viewport")).toBe(
				1440
			);
		});
	});

	// lifecycle
	describe("unmounted hook", () => {
		it("exits and closes the channel", () => {
			const post = vi.spyOn(BroadcastChannel.prototype, "postMessage");
			const close = vi.spyOn(BroadcastChannel.prototype, "close");
			mount().unmount();

			expect(post).toHaveBeenCalledExactlyOnceWith({ on: "remote:exit" });
			expect(close).toHaveBeenCalledOnce();
		});
	});

	// methods
	describe("onBeforeUnload()", () => {
		const src = { changes: "https://getkirby.com/notes" };

		beforeEach(() => {
			vi.useFakeTimers();
			vi.stubGlobal("location", new URL("https://getkirby.com/panel"));
			window.panel.events.subscribe();
		});

		afterEach(() => {
			window.panel.events.unsubscribe();
			vi.useRealTimers();
		});

		it("exits and redirects to the site", () => {
			const post = vi.spyOn(BroadcastChannel.prototype, "postMessage");
			mount({ src });

			window.dispatchEvent(new Event("beforeunload"));
			vi.advanceTimersByTime(50);

			expect(post).toHaveBeenCalledWith({ on: "remote:exit" });
			expect(String(window.location)).toBe(src.changes);
		});

		it("stays in the Panel once the view was left", () => {
			mount({ src }).unmount();

			window.dispatchEvent(new Event("beforeunload"));
			vi.advanceTimersByTime(50);

			expect(String(window.location)).toBe("https://getkirby.com/panel");
		});
	});
});
