import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, Text, View } from 'react-native';

import { AuthButton, AuthField, AuthMessage, AuthShell, authStyles } from '@/components/auth-ui';
import { authRequest } from '@/lib/auth-api';

export default function LoginScreen() {
	const router = useRouter();
	const [email, setEmail] = useState('');
	const [password, setPassword] = useState('');
	const [loading, setLoading] = useState(false);
	const [message, setMessage] = useState('');

	async function signIn() {
		const cleanEmail = email.trim().toLowerCase();
		if (!cleanEmail || !password) {
			setMessage('Enter your email address and password.');
			return;
		}

		setLoading(true);
		setMessage('');
		try {
			const result = await authRequest('login', { email: cleanEmail, password });
			if (!result.user) throw new Error('The server did not return an account.');
			if (result.user.role === 'student') {
				router.replace('/student-dashboard');
			} else if (result.user.role === 'employer') {
				router.replace('/employer-dashboard');
			} else if (result.user.role === 'admin' || result.user.role === 'coordinator') {
				router.replace('/admin-dashboard');
			} else if (result.user.role === 'faculty_supervisor') {
				router.replace('/faculty-supervisor-dashboard');
			} else if (result.user.role === 'lecturer') {
				router.replace('/lecturer-dashboard');
			} else {
				await authRequest('logout', {});
				setMessage('This account role is not supported by the mobile app.');
			}
		} catch (error) {
			setMessage(error instanceof Error ? error.message : 'Sign in failed. Try again.');
		} finally {
			setLoading(false);
		}
	}

	return (
		<AuthShell title="Welcome back." subtitle="Sign in to continue to your internship portal.">
			<AuthField
				label="Email address"
				value={email}
				onChangeText={setEmail}
				placeholder="name@example.com"
				keyboardType="email-address"
				autoCapitalize="none"
				autoComplete="email"
				textContentType="emailAddress"
				returnKeyType="next"
			/>
			<AuthField
				label="Password"
				value={password}
				onChangeText={setPassword}
				placeholder="Enter your password"
				secureTextEntry
				autoComplete="current-password"
				textContentType="password"
				onSubmitEditing={signIn}
			/>
			<Pressable onPress={() => router.push('/forgot-password')} style={authStyles.forgotLink}>
				<Text style={authStyles.link}>Forgot password?</Text>
			</Pressable>
			<AuthMessage message={message} />
			<AuthButton label="Sign in" loading={loading} onPress={signIn} />
			<View style={authStyles.linkRow}>
				<Text style={authStyles.linkPrompt}>New to Fieldnote?</Text>
				<Pressable onPress={() => router.push('/register')}>
					<Text style={authStyles.link}>Create an account</Text>
				</Pressable>
			</View>
		</AuthShell>
	);
}