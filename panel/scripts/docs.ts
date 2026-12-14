/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */

import fs from "fs";
import path from "path";
import { fileURLToPath, pathToFileURL } from "url";
import docgen, { type ComponentDoc, type SlotDescriptor } from "vue-docgen-api";

type Doc = Omit<ComponentDoc, "exportName" | "sourceFiles"> & {
	component: string;
	sourceFile: string;
};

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
	const script = path.dirname(fileURLToPath(import.meta.url));
	const root = path.resolve(script, "../");
	const alias = { "@": path.resolve(root, "./src/") };

	let dist;

	if (file) {
		dist = path.resolve(root, "./tmp");
	} else {
		dist = path.resolve(root, "./dist/ui");
	}

	fs.mkdirSync(dist, { recursive: true });

	// If file argument is not given, get all Vue SFC files (except Lab files)
	const files = file
		? [file]
		: fs
				.globSync("src/components/**/*.vue", {
					cwd: root,
					exclude: ["src/components/Lab/**"]
				})
				.map((file) => path.resolve(root, file));
	const docs = [];

	// Parse each Vue SFC file and write earch result to a separate JSON file
	for (const file of files) {
		// parse with Vue docgen API
		const data = await docgen.parse(file, { alias });

		if (data.tags.internal === undefined) {
			const doc = normalizeDoc(data, path.relative(root, file));

			// write file
			fs.writeFileSync(
				path.resolve(dist, doc.displayName + ".json"),
				JSON.stringify(doc)
			);

			docs.push(doc);
		}
	}

	return docs;
}

// If this file is run from CLI
if (import.meta.url === pathToFileURL(process.argv[1]).href) {
	console.log("Generating UI documentation…");
	// Pass absolute file path from -- argument, if given
	generate(process.argv[2]).then((docs) => {
		console.log(`\x1b[32m✓\x1b[0m ${docs.length} UI docs generated.`);
	});
}
