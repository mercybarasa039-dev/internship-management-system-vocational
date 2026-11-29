import { useEffect, useState } from 'react';
import { Text, View } from 'react-native';
import { useRouter } from 'expo-router';

import { AcademicSelect, academicStyles, type AcademicOverview } from '@/components/academic-ui';
import { AuthButton, AuthField, AuthMessage } from '@/components/auth-ui';
import { DashboardFrame, DashboardLoadState, EmptyState, SectionHeading } from '@/components/dashboard-ui';
import { academicRequest, authRequest, isValidPersonName, type AcademicResponse } from '@/lib/auth-api';

export default function FacultySupervisorDashboardScreen() {
	const router = useRouter();
	const [overview, setOverview] = useState<AcademicOverview | null>(null);
	const [loading, setLoading] = useState(true);
	const [refreshing, setRefreshing] = useState(false);
	const [actionLoading, setActionLoading] = useState('');
	const [error, setError] = useState('');
	const [message, setMessage] = useState('');
	const [lecturerName, setLecturerName] = useState('');
	const [lecturerEmail, setLecturerEmail] = useState('');
	const [lecturerPassword, setLecturerPassword] = useState('');
	const [unassignedLecturerId, setUnassignedLecturerId] = useState('');
	const [applicationId, setApplicationId] = useState('');
	const [lecturerId, setLecturerId] = useState('');

	async function loadOverview() {
		setError('');
		try {
			setOverview(await academicRequest<AcademicOverview>('overview'));
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Faculty dashboard failed to load.');
		} finally {
			setLoading(false);
		}
	}

	useEffect(() => {
		let mounted = true;
		academicRequest<AcademicOverview>('overview')
			.then((result) => {
				if (mounted) setOverview(result);
			})
			.catch((requestError: unknown) => {
				if (mounted) setError(requestError instanceof Error ? requestError.message : 'Faculty dashboard failed to load.');
			})
			.finally(() => {
				if (mounted) setLoading(false);
			});
		return () => {
			mounted = false;
		};
	}, []);

	async function refreshDashboard() {
		setRefreshing(true);
		await loadOverview();
		setRefreshing(false);
	}

	async function runAction(action: string, payload: Record<string, string>) {
		if (action === 'create_lecturer' && !isValidPersonName(payload.full_name ?? '')) {
			setError('Enter a valid full name using at least two letters. Numbers alone are not accepted.');
			setMessage('');
			return;
		}
		setActionLoading(action);
		setError('');
		setMessage('');
		try {
			const result = await academicRequest<AcademicResponse>(action, payload);
			setMessage(result.message ?? 'Changes saved.');
			await loadOverview();
			if (action === 'create_lecturer') {
				setLecturerName('');
				setLecturerEmail('');
				setLecturerPassword('');
			}
			if (action === 'link_lecturer') setUnassignedLecturerId('');
			if (action === 'assign_student') {
				setApplicationId('');
				setLecturerId('');
			}
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'The requested change could not be saved.');
		} finally {
			setActionLoading('');
		}
	}

	async function signOut() {
		try {
			await authRequest('logout', {});
		} finally {
			router.replace('/');
		}
	}

	const lecturers = (overview?.staff ?? []).filter((staff) => staff.staff_type === 'lecturer');
	const placements = overview?.placements ?? [];
	const unassignedPlacements = placements;

	return (
		<DashboardFrame
			roleLabel="Department coordinator"
			name={overview?.user.full_name.split(' ')[0] ?? 'Coordinator'}
			subtitle={`Manage assessors and student placements${overview?.department?.department_name ? ` in ${overview.department.department_name}` : ''}.`}
			refreshing={refreshing}
			onRefresh={refreshDashboard}
			onSignOut={signOut}>
			{!overview || loading ? (
				<DashboardLoadState loading={loading} error={error} onRetry={refreshDashboard} />
			) : (
				<>
					{error ? <AuthMessage message={error} /> : null}
					<AuthMessage message={message} kind="success" />
					{!overview.department ? (
						<DashboardLoadState loading={false} error="This coordinator account is not linked to a department. Contact an administrator." onRetry={refreshDashboard} />
					) : (
						<>
							<SectionHeading title={overview.department.department_name} detail="Your account can manage assessors and placements only in this department." navKey="overview" />

							<View style={academicStyles.card}>
								<Text style={academicStyles.cardTitle}>Add an assessor</Text>
								<Text style={academicStyles.cardDetail}>Create a new assessor account for your department.</Text>
								<AuthField label="Full name" value={lecturerName} onChangeText={setLecturerName} placeholder="Assessor name" autoCapitalize="words" maxLength={100} />
								<AuthField label="Email address" value={lecturerEmail} onChangeText={setLecturerEmail} placeholder="name@example.com" keyboardType="email-address" autoCapitalize="none" />
								<AuthField label="Temporary password" value={lecturerPassword} onChangeText={setLecturerPassword} placeholder="At least 8 characters" secureTextEntry />
								<AuthButton
									label="Create assessor account"
									loading={actionLoading === 'create_lecturer'}
									onPress={() => void runAction('create_lecturer', {
										full_name: lecturerName.trim(),
										email: lecturerEmail.trim(),
										password: lecturerPassword,
									})}
								/>
							</View>

							{overview.unassigned_lecturers.length ? (
								<View style={academicStyles.card}>
									<Text style={academicStyles.cardTitle}>Connect an existing assessor</Text>
									<Text style={academicStyles.cardDetail}>This adds an unassigned assessor account to your department.</Text>
									<AcademicSelect
										label="Assessor account"
										value={unassignedLecturerId}
										options={overview.unassigned_lecturers.map((lecturer) => ({
											value: String(lecturer.user_id),
											label: `${lecturer.full_name} · ${lecturer.email}`,
										}))}
										placeholder="Select an existing assessor"
										onChange={setUnassignedLecturerId}
									/>
									<AuthButton
										label="Add assessor to department"
										loading={actionLoading === 'link_lecturer'}
										onPress={() => void runAction('link_lecturer', { lecturer_id: unassignedLecturerId })}
									/>
								</View>
							) : null}

							<SectionHeading title="Assign an assessor" detail="Only student-selected placements in your department can be assigned. Add another assessor for additional visits." navKey="placements" />
							<View style={academicStyles.card}>
								<AcademicSelect
									label="Student-selected placement"
									value={applicationId}
									options={unassignedPlacements.map((placement) => ({
										value: String(placement.application_id),
										label: `${placement.student_name} · ${placement.internship_title} · ${placement.company_name}`,
									}))}
									placeholder="Select an unassigned placement"
									onChange={(value) => {
										setApplicationId(value);
										setLecturerId('');
									}}
								/>
								<AcademicSelect
									label="Assessor"
									value={lecturerId}
									options={lecturers.map((lecturer) => ({
										value: String(lecturer.user_id),
										label: `${lecturer.full_name} · ${lecturer.email}`,
									}))}
									placeholder="Select a department assessor"
									onChange={setLecturerId}
								/>
								<AuthButton
									label="Assign student"
									loading={actionLoading === 'assign_student'}
									onPress={() => void runAction('assign_student', {
										application_id: applicationId,
										lecturer_id: lecturerId,
									})}
								/>
								{!unassignedPlacements.length ? 								<Text style={academicStyles.note}>There are no student-selected placements in your department.</Text> : null}
								{unassignedPlacements.length && !lecturers.length ? <Text style={academicStyles.note}>Add or connect an assessor before assigning placements.</Text> : null}
							</View>

							<SectionHeading title="Department assessors" detail={`${lecturers.length} assessor${lecturers.length === 1 ? '' : 's'} linked to your department.`} navKey="assessors" />
							{lecturers.length ? (
								<View style={academicStyles.card}>
									<View style={academicStyles.list}>
										{lecturers.map((lecturer) => (
											<View key={lecturer.user_id} style={academicStyles.listRow}>
												<Text style={academicStyles.listTitle}>{lecturer.full_name}</Text>
												<Text style={academicStyles.listDetail}>{lecturer.email}</Text>
											</View>
										))}
									</View>
								</View>
							) : (
								<EmptyState message="No assessors are linked to your department yet." />
							)}

							<SectionHeading title="Selected placements" detail="Students and their academic assessor assignments." navKey="students" />
							{placements.length ? (
								<View style={academicStyles.card}>
									<View style={academicStyles.list}>
										{placements.map((placement) => (
											<View key={placement.application_id} style={academicStyles.listRow}>
												<Text style={academicStyles.listTitle}>{placement.student_name} · {placement.internship_title}</Text>
												<Text style={academicStyles.listDetail}>{placement.student_number || 'No student number'} · {placement.course_name || 'No course'}</Text>
												<Text style={academicStyles.listDetail}>{placement.company_name} · {placement.lecturer_name ? `Assigned to ${placement.lecturer_name}` : 'Not assigned'}</Text>
											</View>
										))}
									</View>
								</View>
							) : (
								<EmptyState message="No accepted placements are linked to your department." />
							)}
						</>
					)}
				</>
			)}
		</DashboardFrame>
	);
}
