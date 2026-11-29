import { Platform } from 'react-native';

export type AccountRole = 'student' | 'employer';

export type AuthUser = {
	id: number;
	full_name: string;
	role: string;
};

export function isValidPersonName(name: string): boolean {
	const cleanName = name.trim();
	const letterCount = cleanName.match(/\p{L}/gu)?.length ?? 0;
	return /^[\p{L}][\p{L}\p{M} .'-]{1,99}$/u.test(cleanName) && letterCount >= 2;
}

type AuthResponse = {
	status: 'success' | 'error';
	message?: string;
	user?: AuthUser;
	departments?: { department_id: number; department_name: string }[];
	debug_code?: string;
};

const AUTH_API_URL =
	Platform.OS === 'web'
		? process.env.EXPO_PUBLIC_WEB_API_URL ??
			process.env.EXPO_PUBLIC_AUTH_API_URL ??
			'http://localhost/intern-system/web/backend/mobile_auth_api.php'
		: process.env.EXPO_PUBLIC_AUTH_API_URL ??
			'http://localhost/intern-system/web/backend/mobile_auth_api.php';
const DASHBOARD_API_URL = AUTH_API_URL.replace('mobile_auth_api.php', 'mobile_dashboard_api.php');
const REQUEST_TIMEOUT_MS = 15_000;

export function backendAssetUrl(relativePath: string): string {
	return new URL(relativePath, AUTH_API_URL.replace('mobile_auth_api.php', '')).toString();
}

async function fetchWithTimeout(url: string, options: RequestInit, requestName: string) {
	const controller = new AbortController();
	const timeout = setTimeout(() => controller.abort(), REQUEST_TIMEOUT_MS);

	try {
		return await fetch(url, { ...options, signal: controller.signal });
	} catch {
		if (controller.signal.aborted) {
			throw new Error(
				`${requestName} timed out. Check that your phone and computer share Wi-Fi, Apache and MySQL are running, and the API address is current.`,
			);
		}
		throw new Error(
			`Cannot reach the PHP API at ${url}. Check that your phone and computer share Wi-Fi and Apache is running.`,
		);
	} finally {
		clearTimeout(timeout);
	}
}

export async function authRequest(
	action: string,
	payload: Record<string, string>,
): Promise<AuthResponse> {
	const response = await fetchWithTimeout(
		AUTH_API_URL,
		{
			method: 'POST',
			credentials: 'include',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ action, ...payload }),
		},
		'Login request',
	);

	let data: AuthResponse;
	const responseText = await response.text();
	try {
		data = JSON.parse(responseText) as AuthResponse;
	} catch {
		if (responseText.includes('Database Connection Failed') || responseText.includes('mysqli::__construct')) {
			throw new Error('The database is not responding. Start MySQL in the XAMPP Control Panel, then try again.');
		}
		throw new Error('The PHP API returned an unreadable response. Check the API URL and PHP errors.');
	}

	if (!response.ok || data.status === 'error') {
		throw new Error(data.message ?? 'The request could not be completed.');
	}
	return data;
}

export type AcademicResponse = {
	status: 'success' | 'error';
	message?: string;
};

export async function academicRequest<T extends AcademicResponse>(
	action: string,
	payload: Record<string, string> = {},
): Promise<T> {
	const url = AUTH_API_URL.replace('mobile_auth_api.php', 'mobile_academic_api.php');
	const response = await fetchWithTimeout(
		url,
		{
			method: 'POST',
			credentials: 'include',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ action, ...payload }),
		},
		'Academic management request',
	);

	let data: T;
	try {
		data = (await response.json()) as T;
	} catch {
		throw new Error('The academic API returned an unreadable response. Check the database setup and PHP errors.');
	}
	if (!response.ok || data.status === 'error') {
		throw new Error(data.message ?? 'The academic request could not be completed.');
	}
	return data;
}

export async function workflowRequest<T extends AcademicResponse>(
	action: string,
	payload: Record<string, string>,
): Promise<T> {
	const url = AUTH_API_URL.replace('mobile_auth_api.php', 'workflow_api.php');
	const response = await fetchWithTimeout(
		url,
		{
			method: 'POST',
			credentials: 'include',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ action, ...payload }),
		},
		'Internship workflow request',
	);

	let data: T;
	try {
		data = (await response.json()) as T;
	} catch {
		throw new Error('The workflow API returned an unreadable response.');
	}
	if (!response.ok || data.status === 'error') {
		throw new Error(data.message ?? 'The workflow request could not be completed.');
	}
	return data;
}

export type WorkflowEvidence = {
	uri: string;
	name: string;
	type: string;
	file?: File | null;
};

export async function workflowUploadRequest<T extends AcademicResponse>(
	action: string,
	payload: Record<string, string>,
	evidence: WorkflowEvidence,
): Promise<T> {
	const form = new FormData();
	form.append('action', action);
	for (const [key, value] of Object.entries(payload)) {
		form.append(key, value);
	}
	if (Platform.OS === 'web' && evidence.file) {
		form.append('evidence', evidence.file);
	} else {
		form.append('evidence', {
			uri: evidence.uri,
			name: evidence.name,
			type: evidence.type,
		} as unknown as Blob);
	}

	const url = AUTH_API_URL.replace('mobile_auth_api.php', 'workflow_api.php');
	const response = await fetchWithTimeout(
		url,
		{ method: 'POST', credentials: 'include', body: form },
		'Logbook evidence upload',
	);
	let data: T;
	try {
		data = (await response.json()) as T;
	} catch {
		throw new Error('The evidence upload returned an unreadable response.');
	}
	if (!response.ok || data.status === 'error') {
		throw new Error(data.message ?? 'The evidence upload could not be completed.');
	}
	return data;
}

export async function internshipRequest<T>(
	endpoint: 'get_internships_api.php' | 'post_internship_api.php',
	payload?: Record<string, string>,
): Promise<T> {
	const baseUrl = AUTH_API_URL.replace('mobile_auth_api.php', '');
	const isRead = endpoint === 'get_internships_api.php' && !payload;
	const url = `${baseUrl}${endpoint}${isRead ? '?action=fetch' : ''}`;
	const response = await fetchWithTimeout(
		url,
		{
			method: isRead ? 'GET' : 'POST',
			credentials: 'include',
			headers: isRead ? { Accept: 'application/json' } : { 'Content-Type': 'application/json' },
			...(!isRead && payload ? { body: JSON.stringify(payload) } : {}),
		},
		'Internship request',
	);
	let data: { status: 'success' | 'error'; message?: string } & T;
	try {
		data = (await response.json()) as { status: 'success' | 'error'; message?: string } & T;
	} catch {
		throw new Error('The internship API returned an unreadable response.');
	}
	if (!response.ok || data.status === 'error') {
		throw new Error(data.message ?? 'The internship request could not be completed.');
	}
	return data;
}

export async function dashboardRequest<T>(): Promise<T> {
	const response = await fetchWithTimeout(
		DASHBOARD_API_URL,
		{
			method: 'GET',
			credentials: 'include',
			headers: { Accept: 'application/json' },
		},
		'Dashboard request',
	);

	let data: { status: 'success' | 'error'; message?: string } & T;
	try {
		data = (await response.json()) as { status: 'success' | 'error'; message?: string } & T;
	} catch {
		throw new Error('The dashboard API returned an unreadable response.');
	}
	if (!response.ok || data.status === 'error') {
		throw new Error(data.message ?? 'Dashboard data could not be loaded.');
	}
	return data;
}