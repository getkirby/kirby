/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */

import fs from "fs";
import os from "os";
import path from "path";
import { pathToFileURL } from "url";
import { isMainThread, parentPort, Worker, workerData } from "worker_threads";
import docgen, { type ComponentDoc, type SlotDescriptor } from "vue-docgen-api";

type Doc = Omit<ComponentDoc, "exportName" | "sourceFiles"> & {
	component: string;
	sourceFile: string;
};

const root = path.resolve(import.meta.dirname, "..");

/**
 * Normalize doc json and strip unnecessary data
 */
export function normalizeDoc(
	{ exportName: _, sourceFiles: __, ...data }: ComponentDoc,
	file: string
): Doc {
	const doc: Doc = {
		...data,
		component:
			"k-" +
			data.displayName.replace(/([a-z0-9])([A-Z])/g, "$1-$2").toLowerCase(),
		sourceFile: file
	};

	// docgen adds the template slots of `.vue` files that
	// mixins are imported from, but mixins can't render slots
	doc.slots = doc.slots?.filter(
		(slot: SlotDescriptor) => slot.mixin === undefined
	);

	for (const access in doc.tags.access ?? []) {
		delete doc.tags.access[access].title;
	}

	for (const type of ["props", "slots", "events", "methods"]) {
		for (const key in doc[type] ?? {}) {
			delete doc[type][key].mixin;
			delete doc[type][key].defaultValue?.func;
			delete doc[type][key].tags?.func;

			for (const access in doc[type][key].tags?.access ?? []) {
				delete doc[type][key].tags?.access[access].title;
			}
		}
	}

	return doc;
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
		path.resolve(dir, doc.displayName + ".json"),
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
