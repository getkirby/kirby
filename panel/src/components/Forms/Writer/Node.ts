import type { InputRule } from "prosemirror-inputrules";
import type { NodeSpec, NodeType } from "prosemirror-model";
import type { Command, Plugin } from "prosemirror-state";
import type { NodeViewConstructor } from "prosemirror-view";
import Extension, { type BaseContext, type Commands } from "./Extension";

export type NodeContext = BaseContext & { type: NodeType };

/**
 * @copyright Bastian Allgeier
 * @license   https://opensource.org/licenses/MIT
 */
export default abstract class Node<
	TOptions extends Record<string, unknown> = Record<string, unknown>
> extends Extension<TOptions> {
	commands(context: NodeContext): Commands {
		return {};
	}

	inputRules(context: NodeContext): InputRule[] {
		return [];
	}

	keys(context: NodeContext): Record<string, Command | (() => void)> {
		return {};
	}

	pasteRules(context: NodeContext): Plugin[] {
		return [];
	}

	get schema(): NodeSpec {
		return {};
	}

	get type(): "node" {
		return "node";
	}

	get view(): NodeViewConstructor | undefined {
		return undefined;
	}
}
