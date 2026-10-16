/**
 * @copyright Bastian Allgeier
 * @license   https://getkirby.com/license
 */

import AuthError from "@/errors/AuthError.js";
import ExternalRequestError from "@/errors/ExternalRequestError.js";
import JsonRequestError from "@/errors/JsonRequestError.js";
import OfflineError from "@/errors/OfflineError.js";
import RedirectError from "@/errors/RedirectError.js";
import RequestError from "@/errors/RequestError.js";
import { HtmlString } from "@/panel/html";
import { isAbortError } from "@/helpers/error";
import { toLowerKeys } from "@/helpers/object";
import { buildUrl, isSameOrigin, makeAbsolute } from "@/helpers/url";
import * as xhr from "./xhr";

/**
 * @since 6.0.0
 */
export interface HttpResponse {
	headers: Headers;
	json: Record<string, unknown> | null;
	ok: boolean;
	status: number;
	statusText: string;
	text: string;
	url: string;
}

export interface PanelResponse extends Omit<HttpResponse, "json"> {
	json: Record<string, unknown>;
}

export type RequestBody =
	| string
	| FormData
	| HTMLFormElement
	| Record<string, unknown>
	| null;

export interface PanelRequestOptions extends Omit<
	RequestInit,
	"body" | "headers" | "referrer"
> {
	body: RequestBody;
	csrf?: string;
	external?: boolean;
	globals?: string | string[];
	headers: Record<string, string>;
	language?: string | null;
	progress?: (percent: number) => void;
	query: Record<string, string | null>;
	referrer?: string;
	translation?: string | null;
}

/**
 * Creates a proper request body
 * @since 4.0.0
 */
export function body(
	data: RequestBody | undefined
): string | FormData | null | undefined {
	// keep FormData as multipart body, e.g. for file uploads
	if (data instanceof FormData) {
		return data;
	}

	if (data instanceof HTMLFormElement) {
		data = Object.fromEntries(new FormData(data));
	}

	if (typeof data === "object" && data !== null) {
		return JSON.stringify(data);
	}

	return data;
}

/**
 * Sends a plain request to a third-party URL without
 * any of the Panel's headers or response handling
 * @since 6.0.0
 */
export async function external(
	url: string | URL,
	options: Partial<PanelRequestOptions> = {}
): Promise<{ request: Request; response: HttpResponse }> {
	// Panel-only options must not reach the third party
	const {
		body: data,
		csrf,
		external,
		globals,
		headers,
		language,
		query,
		referrer,
		translation,
		...rest
	} = options;

	const payload = body(data);

	const req = new Request(buildUrl(url, query), {
		...rest,
		body: payload,
		// without a payload, skip the content type to avoid a CORS preflight
		headers: payload
			? { "content-type": "application/json", ...toLowerKeys(headers ?? {}) }
			: headers
	});

	// no safeFetch: a dead endpoint must not mark the Panel offline
	const raw = await fetch(req);

	const response: HttpResponse = {
		headers: raw.headers,
		json: null,
		ok: raw.ok,
		status: raw.status,
		statusText: raw.statusText,
		text: await raw.text(),
		url: raw.url
	};

	if (raw.headers.get("Content-Type")?.includes("json") === true) {
		try {
			response.json = JSON.parse(response.text);
		} catch {
			// no JsonRequestError: the fatal view renders its text as Panel HTML
		}
	}

	// no RequestError: its message, key and details come from the response
	if (response.ok === false) {
		throw new ExternalRequestError(
			window.panel.t("error.request.failed", { url: req.url }),
			{ request: req, response }
		);
	}

	return {
		request: req,
		response
	};
}

/**
 * Convert globals to comma separated string
 * @since 4.0.0
 */
export function globals(input?: string | string[]): string | undefined {
	if (Array.isArray(input) === true) {
		return input.length ? input.join(",") : undefined;
	}

	return input || undefined;
}

/**
 * Builds all required headers for a request
 * @since 4.0.0
 */
export function headers(
	input: Record<string, string> = {},
	options: Partial<PanelRequestOptions> = {}
): Record<string, string> {
	const result: Record<string, string> = {
		"content-type": "application/json",
		"x-panel": "true",
		...toLowerKeys(input)
	};

	// the browser sets the multipart content type with its boundary
	if (options.body instanceof FormData) {
		delete result["content-type"];
	}

	if (options.csrf) {
		result["x-csrf"] = options.csrf;
	}

	// the content language is per browser tab, the session is not
	if (options.language) {
		result["x-language"] = options.language;
	}

	const globalsHeader = globals(options.globals);

	if (globalsHeader) {
		result["x-panel-globals"] = globalsHeader;
	}

	if (options.referrer) {
		result["x-panel-referrer"] = options.referrer;
	}

	// lets the backend send a new translation when it changed, e.g. on login
	if (options.translation) {
		result["x-panel-translation"] = options.translation;
	}

	return result;
}

/**
 * @since 4.0.0
 */
export function redirect(url: string | URL): never {
	throw new RedirectError(makeAbsolute(url));
}

/**
 * Sends a Panel request to the backend with
 * all the right headers and other options.
 *
 * It also makes sure to redirect requests,
 * which cannot be handled via fetch and
 * throws more useful errors.
 * Pass `external: true` for third-party URLs.
 * @since 4.0.0
 */
export async function request(
	url: string | URL,
	options: Partial<PanelRequestOptions> & { external: true }
): Promise<{ request: Request; response: HttpResponse }>;
export async function request(
	url: string | URL,
	options?: Partial<PanelRequestOptions> & { external?: false }
): Promise<{ request: Request; response: PanelResponse }>;
export async function request(
	url: string | URL,
	options?: Partial<PanelRequestOptions>
): Promise<{ request: Request; response: HttpResponse | PanelResponse }>;
export async function request(
	url: string | URL,
	options: Partial<PanelRequestOptions> = {}
): Promise<{ request: Request; response: HttpResponse | PanelResponse }> {
	if (options.external === true) {
		return await external(url, options);
	}

	// extract Request options from options
	const {
		csrf,
		globals,
		language,
		progress,
		referrer,
		query,
		translation,
		...rest
	} = options;

	// merge with a few defaults
	const init: RequestInit = {
		cache: "no-store",
		credentials: "same-origin",
		mode: "same-origin",
		...rest,
		body: body(options.body),
		headers: headers(options.headers, options)
	};

	// The request object is a nice way to access all the
	// important parts later in errors for example
	const req = new Request(buildUrl(url, query), init);

	// Don't even try to request a
	// cross-origin url. Redirect instead.
	if (isSameOrigin(req.url) === false) {
		return redirect(req.url);
	}

	// parse the JSON response and react on errors
	return await responder(req, await safeFetch(req, progress));
}

/**
 * Try to parse the response and throw
 * matching errors for issues with the response.
 * @since 4.0.0
 */
export async function responder(
	request: Request,
	raw: Response
): Promise<{ request: Request; response: PanelResponse }> {
	const type = raw.headers.get("Content-Type");

	// follow successful non-JSON responses, e.g. a login page;
	// failed ones, e.g. a proxy's error page, are errors instead
	if (raw.ok === true && type?.includes("application/json") === false) {
		return redirect(raw.url);
	}

	const response: PanelResponse = {
		headers: raw.headers,
		json: {},
		ok: raw.ok,
		status: raw.status,
		statusText: raw.statusText,
		text: "",
		url: raw.url
	};

	try {
		response.text = await raw.text();

		// rewrap any `<key>` payloads into HtmlString instances, so that
		// the backend can flag trusted HTML through the same JSON shape
		response.json = HtmlString.resolve(JSON.parse(response.text));
	} catch (error) {
		if (isAbortError(error) === true) {
			throw error;
		}

		throw new JsonRequestError("Invalid JSON response", {
			cause: error,
			request,
			response
		});
	}

	// auth error
	if (response.status === 401) {
		throw new AuthError(`Unauthenticated`, {
			request,
			response
		});
	}

	// request error
	if (response.ok === false) {
		throw new RequestError(`The request to ${response.url} failed`, {
			request,
			response
		});
	}

	return {
		request,
		response
	};
}

/**
 * Fetches a request and converts network errors
 * into a Panel offline state
 */
export async function safeFetch(
	request: Request,
	progress?: (percent: number) => void
): Promise<Response> {
	try {
		// only XMLHttpRequest can report the upload progress
		if (progress !== undefined) {
			return await xhr.send(request, progress);
		}

		return await fetch(request);
	} catch (error) {
		if (isAbortError(error) === true) {
			throw error;
		}

		window.panel?.events?.emit("offline", error);

		throw new OfflineError("Panel is offline", {
			cause: error,
			request
		});
	}
}

export default request;
