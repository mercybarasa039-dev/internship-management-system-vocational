import { useRouter } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, Text, View } from 'react-native';

import { AcademicSelect, type AcademicDepartment } from '@/components/academic-ui';
import {
	AuthButton,
	AuthField,
	AuthMessage,
	AuthShell,
	authStyles,
} from '@/components/auth-ui';
import { AccountRole, authRequest, isValidPersonName } from '@/lib/auth-api';

export default function RegisterScreen() {
	const router = useRouter();
	const [fullName, setFullName] = useState('');
	const [email, setEmail] = useState('');
	const [role, setRole] = useState<AccountRole>('student');
	const [studentNumber, setStudentNumber] = useState('');
	const [courseName, setCourseName] = useState('');
	const [departmentId, setDepartmentId] = useState('');
	const [departments, setDepartments] = useState<AcademicDepartment[]>([]);
	const [departmentError, setDepartmentError] = useState('');
	const [companyName, setCompanyName] = useState('');
	const [jobTitle, setJobTitle] = useState('');
	const [password, setPassword] = useState('');
	const [confirmPassword, setConfirmPassword] = useState('');
	const [loading, setLoading] = useState(false);
	const [message, setMessage] = useState('');
	const [success, setSuccess] = useState(false);

	useEffect(() => {
		let mounted = true;
		authRequest('departments', {})
			.then((result) => {
				if (mounted) setDepartments(result.departments ?? []);
			})
			.catch((error: unknown) => {
				if (mounted) setDepartmentError(error instanceof Error ? error.message : 'Departments could not be loaded.');
			});
		return () => {
			mounted = false;
		};
	}, []);

	async function register() {
		setMessage('');
		setSuccess(false);
		const cleanName = fullName.trim();
		if (!isValidPersonName(cleanName)) {
			setMessage('Enter a valid full name using at least two letters. Numbers alone are not accepted.');
			return;
		}
		if (!email.trim() || !password) {
			setMessage('Complete your email address and password.');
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
		if (role === 'student' && (!studentNumber.trim() || !courseName.trim() || !departmentId)) {
			setMessage('Students need to enter a student number, course, and department.');
			return;
		}
		if (role === 'employer' && !companyName.trim()) {
			setMessage('Enter the name of your company or organization.');
			return;
		}

		setLoading(true);
		try {
			await authRequest('register', {
				full_name: cleanName,
				email: email.trim().toLowerCase(),
				role,
				password,
				student_number: studentNumber.trim(),
				course_name: courseName.trim(),
				department_id: departmentId,
				company_name: companyName.trim(),
				job_title: jobTitle.trim(),
			});
			setSuccess(true);
			setMessage('Your account is ready. Sign in with your new email and password.');
		} catch (error) {
			setMessage(error instanceof Error ? error.message : 'Account creation failed. Try again.');
		} finally {
			setLoading(false);
		}
	}

	return (
		<AuthShell title="Create your account." subtitle="Set up your internship portal profile.">
			<AuthField
				label="Full name"
				value={fullName}
				onChangeText={setFullName}
				placeholder="Your full name"
				maxLength={100}
				autoCapitalize="words"
				autoComplete="name"
				textContentType="name"
			/>
			<AuthField
				label="Email address"
				value={email}
				onChangeText={setEmail}
				placeholder="name@example.com"
				keyboardType="email-address"
				autoCapitalize="none"
				autoComplete="email"
				textContentType="emailAddress"
			/>
			<View>
				<Text style={authStyles.sectionLabel}>I am registering as</Text>
				<View style={authStyles.roleGroup}>
					{(['student', 'employer'] as const).map((option) => (
						<Pressable
							key={option}
							accessibilityRole="radio"
							accessibilityState={{ checked: role === option }}
							onPress={() => setRole(option)}
							style={[
								authStyles.roleOption,
								role === option && authStyles.roleOptionSelected,
							]}>
							<Text
								style={[
									authStyles.roleText,
									role === option && authStyles.roleTextSelected,
								]}>
								{option === 'student' ? 'Student' : 'Workplace supervisor'}
							</Text>
						</Pressable>
					))}
				</View>
			</View>
			{role === 'student' ? (
				<>
					<AuthField
						label="Student number"
						value={studentNumber}
						onChangeText={setStudentNumber}
						placeholder="Your institution student number"
						autoCapitalize="characters"
					/>
					<AuthField
						label="Course or programme"
						value={courseName}
						onChangeText={setCourseName}
						placeholder="e.g. Bachelor of ICT"
						autoCapitalize="words"
					/>
					<AcademicSelect
						label="Department"
						value={departmentId}
						options={departments.map((department) => ({
							value: String(department.department_id),
							label: department.department_name,
						}))}
						placeholder={departments.length ? 'Select your department' : 'No departments available'}
						onChange={setDepartmentId}
					/>
					<AuthMessage message={departmentError || (!departments.length ? 'Ask your institution administrator to set up departments before registering.' : '')} />
				</>
			) : (
				<>
					<AuthField
						label="Company or organization"
						value={companyName}
						onChangeText={setCompanyName}
						placeholder="Organization name"
						autoCapitalize="words"
					/>
					<AuthField
						label="Your job title (optional)"
						value={jobTitle}
						onChangeText={setJobTitle}
						placeholder="e.g. Field Supervisor"
						autoCapitalize="words"
					/>
				</>
			)}
			<AuthField
				label="Password"
				value={password}
				onChangeText={setPassword}
				placeholder="At least 8 characters"
				secureTextEntry
				autoComplete="new-password"
				textContentType="newPassword"
			/>
			<AuthField
				label="Confirm password"
				value={confirmPassword}
				onChangeText={setConfirmPassword}
				placeholder="Re-enter your password"
				secureTextEntry
				autoComplete="new-password"
				textContentType="newPassword"
				onSubmitEditing={register}
			/>
			<AuthMessage message={message} kind={success ? 'success' : 'error'} />
			<AuthButton label="Create account" loading={loading} onPress={register} />
			<View style={authStyles.linkRow}>
				<Text style={authStyles.linkPrompt}>Already registered?</Text>
				<Pressable onPress={() => router.push('/login')}>
					<Text style={authStyles.link}>Sign in</Text>
				</Pressable>
			</View>
		</AuthShell>
	);
}