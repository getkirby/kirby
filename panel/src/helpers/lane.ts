interface Entry {
	key: string;
	reject(reason: unknown): void;
	resolve(ran: boolean): void;
	task: () => Promise<unknown>;
}

/**
 * Creates a lane that runs async tasks one after another
 * in the order they were added. A task added under a key
 * that is still waiting replaces the waiting one and moves
 * to the end of the lane.
 *
 * Resolves with `true` once the task has run or right away
 * with `false` when a newer task replaced it. Rejects with
 * the error of a failed task.
 *
 * @example
 * const run = lane();
 * run("save", () => fetch(url)); // runs right away: true
 * run("save", () => fetch(url)); // replaced by the next one: false
 * run("save", () => fetch(url)); // waits, then runs: true
 *
 * @since 6.1.0
 */
export default function () {
	const waiting: Entry[] = [];
	let running = false;

	async function process() {
		running = true;

		for (let entry = waiting.shift(); entry; entry = waiting.shift()) {
			try {
				await entry.task();
				entry.resolve(true);
			} catch (error) {
				entry.reject(error);
			}
		}

		running = false;
	}

	function run(key: string, task: () => Promise<unknown>): Promise<boolean> {
		return new Promise<boolean>((resolve, reject) => {
			const index = waiting.findIndex((entry) => entry.key === key);

			if (index !== -1) {
				waiting.splice(index, 1)[0].resolve(false);
			}

			waiting.push({ key, reject, resolve, task });

			if (running === false) {
				process();
			}
		});
	}

	return run;
}
