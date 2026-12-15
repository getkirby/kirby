import { mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import Node from "@/components/Misc/Node.vue";
import App from "./app";
import Panel from "./panel";

// a view as plugins register it
const View = { props: ["foo"], render: () => null };

function render(panel: Panel) {
	return mount(App, {
		global: {
			components: { "k-node": Node, "k-test-view": View },
			mocks: { $panel: panel }
		}
	});
}

describe("panel.app", () => {
	describe("render()", () => {
		it("should render nothing when no view component is set", () => {
			const panel = Panel.create(app);
			const wrapper = render(panel);

			expect(wrapper.findComponent(View).exists()).toStrictEqual(false);
		});

		it("should render the current view component with its props", () => {
			const panel = Panel.create(app);
			panel.view.component = "k-test-view";
			panel.view.props = { foo: "bar" };

			const wrapper = render(panel);

			const view = wrapper.findComponent(View);
			expect(view.exists()).toStrictEqual(true);
			expect(view.props()).toStrictEqual({ foo: "bar" });
		});
	});

	describe("render() for composed views", () => {
		it("should render the view as node with its slots", () => {
			const panel = Panel.create(app);
			panel.view.component = "k-test-view";
			panel.view.path = "/system";
			panel.view.props = { foo: "bar" };
			panel.view.slots = { default: [{ tag: "h1", children: ["System"] }] };

			const wrapper = render(panel);

			const node = wrapper.findComponent(Node);
			expect(node.exists()).toStrictEqual(true);
			expect(node.props("node")).toStrictEqual({
				component: "k-test-view",
				props: { foo: "bar" },
				slots: { default: [{ tag: "h1", children: ["System"] }] }
			});
			expect(wrapper.findComponent(View).props()).toStrictEqual({
				foo: "bar"
			});
		});
	});

	describe("created()", () => {
		it("should subscribe to global events and unsubscribe on unmount", () => {
			const panel = Panel.create(app);
			const subscribe = vi.spyOn(panel.events, "subscribe");
			const unsubscribe = vi.spyOn(panel.events, "unsubscribe");

			const wrapper = render(panel);
			expect(subscribe).toHaveBeenCalledOnce();

			wrapper.unmount();
			expect(unsubscribe).toHaveBeenCalledOnce();
		});

		it("should register all created plugins with the instance", () => {
			const panel = Panel.create(app);
			const plugin = vi.fn();
			panel.plugins.created.push(plugin);

			render(panel);

			expect(plugin).toHaveBeenCalledOnce();
		});

		it("should keep registering after a broken created plugin", () => {
			const panel = Panel.create(app);
			const error = vi.spyOn(panel, "error").mockImplementation(() => {});
			const open = vi.spyOn(panel, "open").mockResolvedValue(undefined);
			const broken = new Error("broken");
			const plugin = vi.fn();

			panel.plugins.created.push(() => {
				throw broken;
			}, plugin);

			render(panel);

			expect(plugin).toHaveBeenCalledOnce();
			expect(error).toHaveBeenCalledWith(broken);

			// the rest of created() still runs
			panel.events.emit("popstate");
			expect(open).toHaveBeenCalledOnce();
		});

		it("should open the current location on popstate", () => {
			const panel = Panel.create(app);
			const open = vi.spyOn(panel, "open").mockResolvedValue(undefined);

			render(panel);
			panel.events.emit("popstate");

			expect(open).toHaveBeenCalledWith(window.location.href);
		});

		it("should stop dragging on drop", () => {
			const panel = Panel.create(app);
			const stop = vi.spyOn(panel.drag, "stop");

			render(panel);
			panel.events.emit("drop");

			expect(stop).toHaveBeenCalledOnce();
		});
	});
});
