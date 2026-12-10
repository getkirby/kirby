import { describe, expect, it, vi } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import { defineComponent } from "vue";
import ModelView from "./ModelView.vue";

function panel(isBusy = false) {
	return {
		content: {
			isBusy: vi.fn(() => isBusy),
			unlockBeaconRequest: vi.fn(),
			updateLazy: vi.fn()
		},
		language: { code: "en" }
	};
}

function mount(props = {}, attrs = {}, $panel = panel()) {
	return vueMount(
		defineComponent({ extends: ModelView, template: "<div />" }),
		{
			props: {
				api: "/pages/test",
				lock: { isLocked: false },
				versions: { latest: {}, changes: {} },
				...props
			},
			attrs,
			global: {
				mocks: {
					$events: { on: vi.fn(), off: vi.fn() },
					$panel
				}
			}
		}
	);
}

function unload() {
	return { preventDefault: vi.fn(), returnValue: undefined };
}

describe("k-model-view", () => {
	// methods
	describe("onBeforeUnload()", () => {
		it("lets the editor leave when everything is saved", () => {
			const wrapper = mount();
			const event = unload();
			wrapper.vm.onBeforeUnload(event);
			expect(event.preventDefault).not.toHaveBeenCalled();
		});

		it("warns while content requests are running or waiting", () => {
			const wrapper = mount({}, {}, panel(true));
			const event = unload();
			wrapper.vm.onBeforeUnload(event);
			expect(event.preventDefault).toHaveBeenCalledOnce();
		});

		it("warns while the changes wait for the lazy save", () => {
			const wrapper = mount();
			const event = unload();
			wrapper.vm.onInput({ title: "Draft" });
			wrapper.vm.onBeforeUnload(event);
			expect(event.preventDefault).toHaveBeenCalledOnce();
		});
	});
});
