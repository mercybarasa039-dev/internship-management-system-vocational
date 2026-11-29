import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, Text, View } from 'react-native';

import { AuthButton, AuthField, AuthMessage, AuthShell, authStyles } from '@/components/auth-ui';
import { authRequest } from '@/lib/auth-api';

export default function ForgotPasswordScreen() {
	const router = useRouter();
	const [email, setEmail] = useState('');
	const [code, setCode] = useState('');
	const [password, setPassword] = useState('');
	const [confirmPassword, setConfirmPassword] = useState('');
	const [step, setStep] = useState<'request' | 'reset'>('request');
	const [loading, setLoading] = useState(false);
	const [message, setMessage] = useState('');
	const [success, setSuccess] = useState(false);

	async function requestCode() {
		const cleanEmail = email.trim().toLowerCase();
		if (!cleanEmail || !/^\S+@\S+\.\S+$/.test(cleanEmail)) {
			setMessage('Enter a valid email address.');
			return;
		}
		setLoading(true);
		setMessage('');
		setSuccess(false);
		try {
			const result = await authRequest('request_reset', { email: cleanEmail });
			setStep('reset');
			setSuccess(true);
			setMessage(
				result.debug_code
					? `Development reset code: ${result.debug_code}`
					: result.message ?? 'If that email is registered, a reset code has been sent.',
			);
		} catch (error) {
			setMessage(error instanceof Error ? error.message : 'Could not request a reset code.');
		} finally {
			setLoading(false);
		}
	}

	async function resetPassword() {
		setMessage('');
		setSuccess(false);
		if (!/^\d{6}$/.test(code.trim())) {
			setMessage('Enter the 6-digit reset code.');
			return;
		}
		if (password.length < 8) {
			setMessage('Choose a password with at least 8 characters.');
			return;
		}
		if (password !== confirmPassword) {
			setMessage('The passwords do not match.');
			return;
		}
		setLoading(true);
		try {
			const result = await authRequest('reset_password', {
				email: email.trim().toLowerCase(),
				code: code.trim(),
				password,
			});
			setSuccess(true);
			setMessage(result.message ?? 'Your password has been updated. You can sign in now.');
			setPassword('');
			setConfirmPassword('');
		} catch (error) {
			setMessage(error instanceof Error ? error.message : 'Could not reset your password.');
		} finally {
			setLoading(false);
		}
	}

	return (
		<AuthShell
			title={step === 'request' ? 'Reset your password.' : 'Choose a new password.'}
			subtitle={
				step === 'request'
					? 'Enter the email address on your account to get a verification code.'
					: `Enter the six-digit code sent to ${email.trim()}.`
			}>
			{step === 'request' ? (
				<>
					<AuthField
						label="Email address"
						value={email}
						onChangeText={setEmail}
						placeholder="name@example.com"
						keyboardType="email-address"
						autoCapitalize="none"
						autoComplete="email"
						textContentType="emailAddress"
						onSubmitEditing={requestCode}
					/>
					<AuthMessage message={message} kind={success ? 'success' : 'error'} />
					<AuthButton label="Send reset code" loading={loading} onPress={requestCode} />
				</>
			) : (
				<>
					<AuthMessage message={message} kind={success ? 'success' : 'error'} />
					<AuthField
						label="6-digit reset code"
						value={code}
						onChangeText={(value) => setCode(value.replace(/\D/g, '').slice(0, 6))}
						placeholder="000000"
						keyboardType="number-pad"
						maxLength={6}
					/>
					<AuthField
						label="New password"
						value={password}
						onChangeText={setPassword}
						placeholder="At least 8 characters"
						secureTextEntry
						autoComplete="new-password"
						textContentType="newPassword"
					/>
					<AuthField
						label="Confirm new password"
						value={confirmPassword}
						onChangeText={setConfirmPassword}
						placeholder="Re-enter your password"
						secureTextEntry
						autoComplete="new-password"
						textContentType="newPassword"
						onSubmitEditing={resetPassword}
					/>
					<AuthButton label="Update password" loading={loading} onPress={resetPassword} />
					<Pressable onPress={requestCode} style={authStyles.linkRow}>
						<Text style={authStyles.link}>Send another code</Text>
					</Pressable>
				</>
			)}
			<View style={authStyles.linkRow}>
				<Text style={authStyles.linkPrompt}>Remembered it?</Text>
				<Pressable onPress={() => router.replace('/login')}>
					<Text style={authStyles.link}>Back to sign in</Text>
				</Pressable>
			</View>
		</AuthShell>
	);
}