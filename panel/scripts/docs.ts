/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */

import fs from "fs";
import os from "os";
import path from "path";
import { pathToFileURL } from "url";
import { isMainThread, parentPort, Worker, workerData } from "worker_threads";
import docgen, { type ComponentDoc, type PropDescriptor } from "vue-docgen-api";

type Param = {
	name?: string;
	type?: string;
	description?: string;
};

type Part = {
	name: string;
	description?: string;
	deprecated?: string;
	since?: string;
};

type Tags = Record<string, { description?: string | boolean }[]>;

type Doc = {
	component: string;
	source: string;
	description?: string;
	deprecated?: string;
	since?: string;
	unstable: boolean;
	props: (Part & {
		default?: string;
		required: boolean;
		type?: string;
		values: string[];
	})[];
	slots: (Part & { bindings: Param[] })[];
	events: (Part & { properties: Param[] })[];
	methods: (Part & { params: Param[]; returns?: string })[];
};

const root = path.resolve(import.meta.dirname, "..");

/**
 * Converts the docgen output into the data the Lab docs show
 */
function normalizeDoc(data: ComponentDoc, source: string): Doc {
	const tags = data.tags as Tags;

	return {
		component:
			"k-" +
			toName(data, source)
				.replace(/([a-z0-9])([A-Z])/g, "$1-$2")
				.toLowerCase(),
		source,
		description: data.description,
		deprecated: tag(tags, "deprecated"),
		since: tag(tags, "since"),
		unstable: tags.unstable !== undefined,
		props: props(data),
		slots: slots(data),
		events: events(data),
		methods: methods(data)
	};
}

function events(data: ComponentDoc): Doc["events"] {
	return sort(
		(data.events ?? []).map((event) => ({
			...toPart(event),
			properties: toParams(event.properties)
		}))
	);
}

function methods(data: ComponentDoc): Doc["methods"] {
	return sort(
		(data.methods ?? []).map((method) => ({
			...toPart(method),
			params: toParams(method.params),
			returns: method.returns?.type?.name
		}))
	);
}

function props(data: ComponentDoc): Doc["props"] {
	return sort(
		(data.props ?? [])
			// skip internal props and props unset with `null`
			.filter((prop) => prop.tags?.internal === undefined)
			.filter((prop) => prop.type?.name !== "null")
			.map((prop) => ({
				...toPart(prop),
				default: toDefault(prop),
				required: prop.required ?? false,
				type: prop.type?.name,
				values: prop.values ?? []
			}))
	);
}

function slots(data: ComponentDoc): Doc["slots"] {
	return sort(
		(data.slots ?? [])
			// docgen adds the template slots of `.vue` files that
			// mixins are imported from, but mixins can't render slots
			.filter((slot) => slot.mixin === undefined)
			.map((slot) => ({
				...toPart(slot),
				bindings: toParams(slot.bindings)
			}))
	);
}

function sort<T extends Part>(parts: T[]): T[] {
	return parts.sort((a, b) => (a.name < b.name ? -1 : a.name > b.name ? 1 : 0));
}

function tag(tags: Tags | undefined, name: string): string | undefined {
	const value = tags?.[name]?.[0]?.description;
	return typeof value === "string" ? value : undefined;
}

/**
 * Returns the default value without the
 * factory function that wraps it
 */
function toDefault(prop: PropDescriptor): string | undefined {
	const value = prop.defaultValue?.value;

	if (value === undefined) {
		// boolean props without a default are `false`
		return prop.type?.name.startsWith("boolean") ? "false" : undefined;
	}

	return (
		value.match(/function\(\) {.*return (.*);.*}/s)?.[1] ??
		value.match(/\(\) => \((.*)\)/s)?.[1] ??
		value.match(/\(\) => (.*)/s)?.[1] ??
		value
	);
}

/**
 * Returns the component name without the `k-` prefix;
 * docgen takes the `name` option (`k-tree`) as display name
 */
function toName(data: ComponentDoc, file: string): string {
	if (data.displayName.startsWith("k-") === true) {
		return path.basename(file, ".vue");
	}

	return data.displayName;
}

function toParams(
	params: {
		name?: string;
		type?: { name?: string; names?: string[] };
		description?: string | boolean;
	}[] = []
): Param[] {
	return params.map((param) => ({
		name: param.name,
		// event properties list `names`, method params
		// and slot bindings a single `name`
		type: param.type?.names?.[0] ?? param.type?.name,
		description:
			typeof param.description === "string" ? param.description : undefined
	}));
}

function toPart(part: {
	name?: string;
	description?: string;
	tags?: unknown;
}): Part {
	return {
		name: part.name ?? "",
		description: part.description,
		deprecated: tag(part.tags as Tags, "deprecated"),
		since: tag(part.tags as Tags, "since")
	};
}

/**
 * Generates JSON files for the Vue component
 * passed to the function, or all Vue components
 * if no argument is given.
 */
export default async function generate(file?: string): Promise<Doc[]> {
	const dir = path.resolve(root, file === undefined ? "dist/ui" : "tmp");
	fs.mkdirSync(dir, { recursive: true });

	// a single component (in dev mode) is parsed right away
	if (file !== undefined) {
		const doc = await write(file, dir);
		return doc === null ? [] : [doc];
	}

	// all Vue SFC files (except Lab files)
	const files = fs
		.globSync("src/components/**/*.vue", {
			cwd: root,
			exclude: ["src/components/Lab/**"]
		})
		.map((file) => path.resolve(root, file));

	return parallel(files, dir);
}

/**
 * Spreads the files across worker threads, as
 * parsing the components is bound by the CPU
 */
async function parallel(files: string[], dir: string): Promise<Doc[]> {
	const docs: Doc[] = [];
	const threads = Math.min(os.availableParallelism(), files.length);
	const workers = Array.from(
		{ length: threads },
		() => new Worker(new URL(import.meta.url), { workerData: dir })
	);

	try {
		// each worker gets the next file once it is done with its last one
		await Promise.all(
			workers.map(
				(worker) =>
					new Promise<void>((resolve, reject) => {
						function next(): void {
							const file = files.shift();

							if (file === undefined) {
								resolve();
							} else {
								worker.postMessage(file);
							}
						}

						worker.on("message", (doc: Doc | null) => {
							if (doc !== null) {
								docs.push(doc);
							}

							next();
						});

						worker.once("error", reject);
						next();
					})
			)
		);
	} finally {
		await Promise.all(workers.map((worker) => worker.terminate()));
	}

	return docs;
}

/**
 * Parses the Vue component and writes its doc into the
 * directory as JSON file, unless the component is internal
 */
async function write(file: string, dir: string): Promise<Doc | null> {
	const data = await docgen.parse(file, {
		alias: { "@": path.resolve(root, "src") }
	});

	if (data.tags.internal !== undefined) {
		return null;
	}

	const doc = normalizeDoc(data, path.relative(root, file));

	fs.writeFileSync(
		path.resolve(dir, toName(data, file) + ".json"),
		JSON.stringify(doc)
	);

	return doc;
}

// worker threads write the docs of the files they receive
if (isMainThread === false) {
	parentPort?.on("message", async (file: string) => {
		parentPort?.postMessage(await write(file, workerData));
	});
}

// If this file is run from CLI (but not in a worker
// thread, which gets the same arguments)
if (
	isMainThread === true &&
	import.meta.url === pathToFileURL(process.argv[1]).href
) {
	console.log("Generating UI documentation…");
	// Pass absolute file path from -- argument, if given
	generate(process.argv[2]).then((docs) => {
		console.log(`\x1b[32m✓\x1b[0m ${docs.length} UI docs generated.`);
	});
}
