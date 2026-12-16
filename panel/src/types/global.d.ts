import type Panel from "@/panel/panel";

declare global {
	interface Window {
		panel: Panel;
		panelPlugins?: string[];
		panelState: Record<string, unknown>;
	}
}

export {};
