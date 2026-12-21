import { afterEach, describe, expect, it } from "@test/unit";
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
});
