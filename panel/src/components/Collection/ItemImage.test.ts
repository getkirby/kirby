import { describe, it, expect } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import IconFrame from "@/components/Layout/Frame/IconFrame.vue";
import ImageFrame from "@/components/Layout/Frame/ImageFrame.vue";
import ItemImage from "./ItemImage.vue";

function mount(
	props: Record<string, unknown> = {},
	attrs: Record<string, unknown> = {}
) {
	return vueMount(ItemImage, {
		props: { image: {}, ...props },
		attrs
	});
}

describe("k-item-image", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, IconFrame, "k-item-image");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);
		it.inheritsNoAttrs(mount);
	});

	// props
	describe("image prop", () => {
		it("passes through image props as attrs", () => {
			const wrapper = mount({ image: { back: "black" } });
			expect(wrapper.findComponent(IconFrame).props()).toMatchObject({
				back: "black"
			});
		});

		it("sets cover to true by default", () => {
			const wrapper = mount({ image: {} });
			expect(wrapper.findComponent(IconFrame).props()).toMatchObject({
				cover: true
			});
		});

		it("lets the image turn cover off", () => {
			const wrapper = mount({ image: { cover: false } });
			expect(wrapper.findComponent(IconFrame).props()).toMatchObject({
				cover: false
			});
		});

		it("passes the icon options to the icon frame", () => {
			const wrapper = mount({ image: { color: "blue", icon: "page" } });
			expect(wrapper.findComponent(IconFrame).props()).toMatchObject({
				color: "blue",
				icon: "page"
			});
		});
	});

	describe("layout prop", () => {
		it("sets ratio to auto in the default list layout", () => {
			const wrapper = mount({ image: { ratio: "1/1" } });
			expect(wrapper.findComponent(IconFrame).props()).toMatchObject({
				ratio: "auto"
			});
		});

		it("sets ratio to auto in list layout", () => {
			const wrapper = mount({ image: { ratio: "1/1" }, layout: "list" });
			expect(wrapper.findComponent(IconFrame).props()).toMatchObject({
				ratio: "auto"
			});
		});

		it("uses image ratio in non-list layout", () => {
			const wrapper = mount({ image: { ratio: "16/9" }, layout: "cards" });
			expect(wrapper.findComponent(IconFrame).props()).toMatchObject({
				ratio: "16/9"
			});
		});
	});

	// computed
	describe("component computed", () => {
		it("renders k-icon-frame when image has no src", () => {
			const wrapper = mount({ image: { icon: "file" } });
			expect(wrapper.findComponent(IconFrame).element).toBe(wrapper.element);
		});

		it("renders k-image-frame when image has a src", () => {
			const wrapper = mount({ image: { src: "/image.jpg" } });
			expect(wrapper.findComponent(ImageFrame).element).toBe(wrapper.element);
		});
	});
});
