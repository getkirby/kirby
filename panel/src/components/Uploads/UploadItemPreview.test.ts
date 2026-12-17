import { describe, expect, it } from "@test/unit";
import { mount as vueMount } from "@vue/test-utils";
import IconFrame from "@/components/Layout/Frame/IconFrame.vue";
import ImageFrame from "@/components/Layout/Frame/ImageFrame.vue";
import UploadItemPreview from "./UploadItemPreview.vue";

function mount(props = {}, attrs = {}) {
	return vueMount(UploadItemPreview, {
		props: { type: "image/png", url: "blob:a", ...props },
		attrs
	});
}

describe("k-upload-item-preview", () => {
	// $el
	describe("element", () => {
		it.rendersAs(mount, "A", "k-upload-item-preview");
		it.acceptsClass(mount);
		it.acceptsStyle(mount);

		it("opens the upload in a new window", () => {
			const wrapper = mount();
			expect(wrapper.attributes()).toMatchObject({
				"aria-label": "open.newWindow",
				href: "blob:a",
				target: "_blank"
			});
		});
	});

	// props
	describe("back prop", () => {
		it("sets the back of the image", () => {
			const wrapper = mount({ back: "white" });
			expect(wrapper.findComponent(ImageFrame).props()).toMatchObject({
				back: "white"
			});
		});

		it("sets the back of the icon", () => {
			const wrapper = mount({ back: "white", type: "text/plain" });
			expect(wrapper.findComponent(IconFrame).props()).toMatchObject({
				back: "white"
			});
		});
	});

	describe("color prop", () => {
		it("replaces the color of the icon", () => {
			const wrapper = mount({ color: "blue-500", type: "text/plain" });
			expect(wrapper.findComponent(IconFrame).props()).toMatchObject({
				color: "blue-500"
			});
		});
	});

	describe("cover prop", () => {
		it("fits the image", () => {
			const wrapper = mount({ cover: false });
			expect(wrapper.findComponent(ImageFrame).props()).toMatchObject({
				cover: false
			});
		});
	});

	describe("icon prop", () => {
		it("replaces the icon", () => {
			const wrapper = mount({ icon: "document", type: "text/plain" });
			expect(wrapper.findComponent(IconFrame).props()).toMatchObject({
				icon: "document"
			});
		});
	});

	describe("type prop", () => {
		it.each([
			"image/jpeg",
			"image/jpg",
			"image/gif",
			"image/png",
			"image/webp",
			"image/avif",
			"image/svg+xml"
		])("previews a %s image", (type) => {
			const image = mount({ type }).findComponent(ImageFrame);
			expect(image.props()).toMatchObject({
				back: "pattern",
				cover: true,
				src: "blob:a"
			});
		});

		it.each([
			["image/heic", "image", "orange-500"],
			["audio/mpeg", "audio", "aqua-500"],
			["video/mp4", "video", "yellow-500"],
			["application/pdf", "file", "white"]
		])("shows an icon for %s", (type, icon, color) => {
			const frame = mount({ type }).findComponent(IconFrame);
			expect(mount({ type }).findComponent(ImageFrame).exists()).toBe(false);
			expect(frame.props()).toMatchObject({
				back: "black",
				color,
				icon,
				ratio: "1/1"
			});
		});

		it("shows a file icon without type", () => {
			const frame = mount({ type: undefined }).findComponent(IconFrame);
			expect(frame.props()).toMatchObject({ icon: "file" });
		});
	});
});
