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
		it("shows the scale of the browser", async () => {
			const wrapper = mount();
			const scale = () => wrapper.find(".k-preview-browser-scale");

			expect(scale().exists()).toBe(false);

			wrapper.findComponent(PreviewBrowser).vm.$emit("scale", 0.5);
			await wrapper.vm.$nextTick();

			expect(scale().text()).toBe("50%");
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
