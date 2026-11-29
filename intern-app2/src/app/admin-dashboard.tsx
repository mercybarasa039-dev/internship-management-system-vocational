import { useEffect, useMemo, useState } from 'react';
import { Platform, Share, Text, View } from 'react-native';
import { useRouter } from 'expo-router';

import { AcademicSelect, academicStyles, type AcademicOverview, type AcademicPlacement, type AcademicStudent } from '@/components/academic-ui';
import {
	AuthButton,
	AuthField,
	AuthMessage,
} from '@/components/auth-ui';
import {
	DashboardFrame,
	DashboardLoadState,
	EmptyState,
	MetricTile,
	SectionHeading,
	dashboardStyles,
} from '@/components/dashboard-ui';
import { academicRequest, authRequest, isValidPersonName, type AcademicResponse, workflowRequest } from '@/lib/auth-api';

export default function AdminDashboardScreen() {
	const router = useRouter();
	const [overview, setOverview] = useState<AcademicOverview | null>(null);
	const [loading, setLoading] = useState(true);
	const [refreshing, setRefreshing] = useState(false);
	const [actionLoading, setActionLoading] = useState('');
	const [error, setError] = useState('');
	const [message, setMessage] = useState('');
	const [departmentName, setDepartmentName] = useState('');
	const [selectedDepartmentId, setSelectedDepartmentId] = useState('');
	const [studentId, setStudentId] = useState('');
	const [studentNumber, setStudentNumber] = useState('');
	const [studentCourse, setStudentCourse] = useState('');
	const [supervisorName, setSupervisorName] = useState('');
	const [supervisorEmail, setSupervisorEmail] = useState('');
	const [supervisorPassword, setSupervisorPassword] = useState('');
	const [lecturerName, setLecturerName] = useState('');
	const [lecturerEmail, setLecturerEmail] = useState('');
	const [lecturerPassword, setLecturerPassword] = useState('');
	const [companyName, setCompanyName] = useState('');
	const [companyIndustry, setCompanyIndustry] = useState('');
	const [companyAddress, setCompanyAddress] = useState('');
	const [companyEmail, setCompanyEmail] = useState('');
	const [unassignedLecturerId, setUnassignedLecturerId] = useState('');
	const [applicationId, setApplicationId] = useState('');
	const [assignmentLecturerId, setAssignmentLecturerId] = useState('');
	const [signoffComments, setSignoffComments] = useState<Record<number, string>>({});

	async function loadOverview() {
		setError('');
		try {
			setOverview(await academicRequest<AcademicOverview>('overview'));
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Academic dashboard failed to load.');
		} finally {
			setLoading(false);
		}
	}

	async function verifyCompany(companyId: number, decision: 'verified' | 'rejected') {
		const action = `${decision === 'verified' ? 'verify' : 'reject'}-${companyId}`;
		setActionLoading(action);
		setError('');
		setMessage('');
		try {
			const result = await workflowRequest<{ status: 'success' | 'error'; message?: string }>(
				'verify_company',
				{ company_id: String(companyId), decision },
			);
			setMessage(result.message ?? 'Host verification updated.');
			await loadOverview();
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Host verification failed.');
		} finally {
			setActionLoading('');
		}
	}

	async function exportDepartmentReport() {
		setActionLoading('export-report');
		setError('');
		setMessage('');
		try {
			const rows = overview?.placements ?? [];
			const header = ['Department', 'Student', 'Student number', 'Course', 'Host', 'Placement', 'Assessors', 'Approved hours', 'Required hours', 'Workplace score %', 'Assessor score %', 'Department sign-off'];
			const quote = (value: string | number | null | undefined) => `"${String(value ?? '').replaceAll('"', '""')}"`;
			const csv = [header, ...rows.map((row) => [
				row.department_name,
				row.student_name,
				row.student_number,
				row.course_name,
				row.company_name,
				row.internship_title,
				row.lecturer_name,
				row.approved_hours ?? 0,
				row.required_hours ?? 480,
				row.workplace_score ?? '',
				row.assessor_score ?? '',
				row.signoff_status ?? 'pending',
			])].map((row) => row.map(quote).join(',')).join('\r\n');
			if (Platform.OS === 'web') {
				const blob = new Blob([csv], { type: 'text/csv;charset=utf-8' });
				const url = URL.createObjectURL(blob);
				const anchor = document.createElement('a');
				anchor.href = url;
				anchor.download = 'department-grade-sheet.csv';
				anchor.click();
				URL.revokeObjectURL(url);
			} else {
				await Share.share({ title: 'Department grade sheet', message: csv });
			}
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'The CSV report could not be exported.');
		} finally {
			setActionLoading('');
		}
	}

	async function signOff(applicationId: number, decision: 'signed_off' | 'returned') {
		setActionLoading(`signoff-${applicationId}`);
		setError('');
		setMessage('');
		try {
			const result = await workflowRequest<{ status: 'success' | 'error'; message?: string }>(
				'department_signoff',
				{ application_id: String(applicationId), decision, comments: signoffComments[applicationId] ?? '' },
			);
			setMessage(result.message ?? 'Department review saved.');
			await loadOverview();
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Department sign-off failed.');
		} finally {
			setActionLoading('');
		}
	}

	async function registerCompany() {
		await runAction('register_company', {
			company_name: companyName.trim(),
			industry: companyIndustry.trim(),
			address: companyAddress.trim(),
			contact_email: companyEmail.trim(),
		});
	}

	async function reassignAssessor() {
		if (!selectedPlacement?.supervision_id) {
			setError('Select a placement that already has an assessor assignment.');
			return;
		}
		setActionLoading('reassign_assessor');
		setError('');
		setMessage('');
		try {
			const result = await workflowRequest<{ status: 'success' | 'error'; message?: string }>(
				'reassign_assessor',
				{
					supervision_id: String(selectedPlacement.supervision_id),
					assessor_id: assignmentLecturerId,
				},
			);
			setMessage(result.message ?? 'Assessor reassigned.');
			setAssignmentLecturerId('');
			await loadOverview();
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Assessor reassignment failed.');
		} finally {
			setActionLoading('');
		}
	}

	useEffect(() => {
		let mounted = true;
		academicRequest<AcademicOverview>('overview')
			.then((result) => {
				if (mounted) setOverview(result);
			})
			.catch((requestError: unknown) => {
				if (mounted) setError(requestError instanceof Error ? requestError.message : 'Academic dashboard failed to load.');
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
		if (['create_coordinator', 'create_lecturer'].includes(action) && !isValidPersonName(payload.full_name ?? '')) {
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
			if (action === 'create_department') setDepartmentName('');
			if (action === 'create_coordinator') {
				setSupervisorName('');
				setSupervisorEmail('');
				setSupervisorPassword('');
			}
			if (action === 'create_lecturer') {
				setLecturerName('');
				setLecturerEmail('');
				setLecturerPassword('');
			}
			if (action === 'register_company') {
				setCompanyName('');
				setCompanyIndustry('');
				setCompanyAddress('');
				setCompanyEmail('');
			}
			if (action === 'link_lecturer') setUnassignedLecturerId('');
			if (action === 'set_student_department') {
				setStudentId('');
				setStudentNumber('');
				setStudentCourse('');
			}
			if (action === 'assign_student') {
				setApplicationId('');
				setAssignmentLecturerId('');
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

	const departmentId = selectedDepartmentId || String(overview?.departments[0]?.department_id ?? '');
	const departments = useMemo(
		() => overview?.departments ?? [],
		[overview?.departments],
	);
	const placements = overview?.placements ?? [];
	const selectedPlacement = placements.find((placement) => String(placement.application_id) === applicationId);
	const selectedStudent = overview?.students.find((student) => String(student.student_id) === studentId);
	const assignmentLecturers = (overview?.staff ?? []).filter(
		(staff) => staff.staff_type === 'lecturer'
			&& Number(staff.department_id) === Number(selectedPlacement?.department_id),
	);
	const departmentOptions = departments.map((department) => ({
		value: String(department.department_id),
		label: department.department_name,
	}));
	const studentOptions = (overview?.students ?? []).map((student) => ({
		value: String(student.student_id),
		label: `${student.student_name} · ${student.student_number || 'Profile incomplete'}`,
	}));
	const placementOptions = placements.map((placement) => ({
		value: String(placement.application_id),
		label: `${placement.student_name} · ${placement.department_name} · ${placement.internship_title}`,
	}));

	return (
		<DashboardFrame
			roleLabel={overview?.role === 'coordinator' ? 'Department coordinator' : 'Institution administrator'}
			name={overview?.user.full_name.split(' ')[0] ?? 'Administrator'}
			subtitle={overview?.role === 'coordinator' ? `Manage student placements in ${overview.department?.department_name ?? 'your department'}.` : 'Manage institute-wide academic setup and student placements.'}
			refreshing={refreshing}
			onRefresh={refreshDashboard}
			onSignOut={signOut}>
			{!overview || loading ? (
				<DashboardLoadState loading={loading} error={error} onRetry={refreshDashboard} />
			) : (
				<>
					<AuthMessage message={message} kind="success" />
					<SectionHeading title={overview.role === 'coordinator' ? 'Department overview' : 'Institution overview'} detail={overview.role === 'coordinator' ? `Your scope is ${overview.department?.department_name ?? 'your assigned department'}.` : 'Administrator access covers every department.'} navKey="overview" />
					<View style={dashboardStyles.metrics}>
						<MetricTile label="Departments" value={departments.length} detail="faculties" />
						<MetricTile label="Department coordinators" value={overview.staff.filter((item) => item.staff_type === 'coordinator' || item.staff_type === 'faculty_supervisor').length} detail="linked" />
						<MetricTile label="Assessors" value={overview.staff.filter((item) => item.staff_type === 'lecturer').length} detail="linked" />
						<MetricTile label="Accepted placements" value={(overview.placements ?? []).length} detail="all departments" />
					</View>

					{error ? <AuthMessage message={error} /> : null}

					{overview.role === 'admin' ? (
					<>
					<SectionHeading title="Register a verified host" detail="Organizations registered here are immediately marked as institution-verified." navKey="hosts" />
					<View style={academicStyles.card}>
						<AuthField label="Organization name" value={companyName} onChangeText={setCompanyName} placeholder="Registered organization name" autoCapitalize="words" />
						<AuthField label="Industry" value={companyIndustry} onChangeText={setCompanyIndustry} placeholder="e.g. Automotive, construction, ICT" autoCapitalize="words" />
						<AuthField label="Address" value={companyAddress} onChangeText={setCompanyAddress} placeholder="Workplace location or address" />
						<AuthField label="Contact email (optional)" value={companyEmail} onChangeText={setCompanyEmail} placeholder="contact@example.org" keyboardType="email-address" autoCapitalize="none" />
						<AuthButton label="Register verified host" loading={actionLoading === 'register_company'} onPress={() => void registerCompany()} />
					</View>

					<SectionHeading title="Host organization verification" detail="Review organizations created during workplace supervisor registration." />
					{overview.companies?.length ? (
						<View style={academicStyles.card}>
							<View style={academicStyles.list}>
								{overview.companies.map((company) => (
									<View key={company.company_id} style={academicStyles.listRow}>
										<Text style={academicStyles.listTitle}>{company.company_name} · {company.verification_status}</Text>
										<Text style={academicStyles.listDetail}>{company.industry} · {company.address || 'No address'} · {company.contact_email || 'No contact email'}</Text>
										{company.verification_status !== 'verified' ? (
											<View style={styles.inlineActions}>
												<AuthButton label="Verify" loading={actionLoading === `verify-${company.company_id}`} onPress={() => void verifyCompany(company.company_id, 'verified')} />
												<AuthButton label="Reject" loading={actionLoading === `reject-${company.company_id}`} onPress={() => void verifyCompany(company.company_id, 'rejected')} />
											</View>
										) : null}
									</View>
								))}
							</View>
						</View>
					) : <EmptyState message="No host organizations are registered yet." />}

					<SectionHeading title="Department setup" detail="Add the departments used as faculties before assigning staff and students." navKey="departments" />
					<View style={academicStyles.card}>
						<Text style={academicStyles.cardTitle}>Add a department</Text>
						<AuthField
							label="Department name"
							value={departmentName}
							onChangeText={setDepartmentName}
							placeholder="e.g. Faculty of Computing"
							autoCapitalize="words"
							maxLength={100}
						/>
						<AuthButton
							label="Add department"
							loading={actionLoading === 'create_department'}
							onPress={() => void runAction('create_department', { department_name: departmentName.trim() })}
						/>
					</View>

					<SectionHeading title="Department coordinators" detail="Create a coordinator account to manage placements and department assessors." />
					<View style={academicStyles.card}>
						<Text style={academicStyles.cardTitle}>Add a department coordinator</Text>
						<AcademicSelect
							label="Department"
							value={departmentId}
							options={departmentOptions}
							placeholder="Select a department"
							onChange={setSelectedDepartmentId}
						/>
						<AuthField label="Full name" value={supervisorName} onChangeText={setSupervisorName} placeholder="Coordinator name" autoCapitalize="words" maxLength={100} />
						<AuthField label="Email address" value={supervisorEmail} onChangeText={setSupervisorEmail} placeholder="name@example.com" keyboardType="email-address" autoCapitalize="none" />
						<AuthField label="Temporary password" value={supervisorPassword} onChangeText={setSupervisorPassword} placeholder="At least 8 characters" secureTextEntry />
						<AuthButton
							label="Create coordinator account"
							loading={actionLoading === 'create_coordinator'}
							onPress={() => void runAction('create_coordinator', {
								department_id: departmentId,
								full_name: supervisorName.trim(),
								email: supervisorEmail.trim(),
								password: supervisorPassword,
							})}
						/>
						{!departments.length ? <Text style={academicStyles.note}>Add a department first to create a coordinator account.</Text> : null}
					</View>

					<SectionHeading title="Student departments" detail="Link student profiles to a department before they can appear in faculty assignments." />
					<View style={academicStyles.card}>
						<Text style={academicStyles.cardTitle}>Place a student in a department</Text>
						<AcademicSelect label="Student" value={studentId} options={studentOptions} placeholder="Select a student" onChange={setStudentId} />
						{selectedStudent && !selectedStudent.student_number ? (
							<>
								<Text style={academicStyles.note}>This account has no student profile. Enter the details to create one while assigning its department.</Text>
								<AuthField label="Student number" value={studentNumber} onChangeText={setStudentNumber} placeholder="Student number" autoCapitalize="characters" />
								<AuthField label="Course or programme" value={studentCourse} onChangeText={setStudentCourse} placeholder="e.g. Bachelor of ICT" autoCapitalize="words" />
							</>
						) : null}
						<AcademicSelect label="Department" value={departmentId} options={departmentOptions} placeholder="Select a department" onChange={setSelectedDepartmentId} />
						<AuthButton
							label="Save student department"
							loading={actionLoading === 'set_student_department'}
							onPress={() => void runAction('set_student_department', {
								student_id: studentId,
								department_id: departmentId,
								student_number: studentNumber.trim(),
								course_name: studentCourse.trim(),
							})}
						/>
					</View>

					<SectionHeading title="Academic assessors" detail="Create an assessor account or connect an existing assessor to a department." navKey="assessors" />
					<View style={academicStyles.card}>
						<Text style={academicStyles.cardTitle}>Create an assessor account</Text>
						<AcademicSelect label="Department" value={departmentId} options={departmentOptions} placeholder="Select a department" onChange={setSelectedDepartmentId} />
						<AuthField label="Full name" value={lecturerName} onChangeText={setLecturerName} placeholder="Assessor name" autoCapitalize="words" maxLength={100} />
						<AuthField label="Email address" value={lecturerEmail} onChangeText={setLecturerEmail} placeholder="name@example.com" keyboardType="email-address" autoCapitalize="none" />
						<AuthField label="Temporary password" value={lecturerPassword} onChangeText={setLecturerPassword} placeholder="At least 8 characters" secureTextEntry />
						<AuthButton
							label="Create assessor account"
							loading={actionLoading === 'create_lecturer'}
							onPress={() => void runAction('create_lecturer', {
								department_id: departmentId,
								full_name: lecturerName.trim(),
								email: lecturerEmail.trim(),
								password: lecturerPassword,
							})}
						/>
					</View>
					<View style={academicStyles.card}>
						<Text style={academicStyles.cardTitle}>Connect an existing assessor</Text>
						<AcademicSelect
							label="Unassigned assessor"
							value={unassignedLecturerId}
							options={overview.unassigned_lecturers.map((lecturer) => ({
								value: String(lecturer.user_id),
								label: `${lecturer.full_name} · ${lecturer.email}`,
							}))}
							placeholder="Select an existing assessor"
							onChange={setUnassignedLecturerId}
						/>
						<AcademicSelect label="Department" value={departmentId} options={departmentOptions} placeholder="Select a department" onChange={setSelectedDepartmentId} />
						<AuthButton
							label="Link assessor to department"
							loading={actionLoading === 'link_lecturer'}
							onPress={() => void runAction('link_lecturer', { lecturer_id: unassignedLecturerId, department_id: departmentId })}
						/>
						{!overview.unassigned_lecturers.length ? <Text style={academicStyles.note}>There are no unassigned assessor accounts.</Text> : null}
					</View>
					<SectionHeading title="Institute-wide summary" detail="Placement, student, hours, and sign-off totals by department." navKey="reports" />
					{overview.department_reports?.length ? (
						<View style={academicStyles.card}>
							<View style={academicStyles.list}>
								{overview.department_reports.map((report) => (
									<View key={report.department_id} style={academicStyles.listRow}>
										<Text style={academicStyles.listTitle}>{report.department_name}</Text>
										<Text style={academicStyles.listDetail}>{report.students} students · {report.selected_placements} selected placements</Text>
										<Text style={academicStyles.listDetail}>{report.approved_hours} approved hours · {report.signed_off_students} signed off</Text>
									</View>
								))}
							</View>
						</View>
					) : <EmptyState message="Department summary will appear after departments and student records are added." />}
					</>
					) : null}

					{overview.role === 'coordinator' ? (
						<>
							<SectionHeading title="Register a department assessor" detail={`Create an assessor account linked directly to ${overview.department?.department_name ?? 'your department'}. They can then sign in to their assessor dashboard.`} navKey="assessors" />
							<View style={academicStyles.card}>
								<AuthField label="Assessor full name" value={lecturerName} onChangeText={setLecturerName} placeholder="Assessor name" autoCapitalize="words" maxLength={100} />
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
						</>
					) : null}

					<SectionHeading title="Placement assignments" detail="Only student-selected, host-approved placements appear. Add multiple assessors for separate supervision visits." navKey="placements" />
					<View style={academicStyles.card}>
						<Text style={academicStyles.cardTitle}>Assign an assessor</Text>
						<AcademicSelect 						label="Student-selected placement" value={applicationId} options={placementOptions} placeholder="Select a placement" onChange={(value) => {
							setApplicationId(value);
							setAssignmentLecturerId('');
						}} />
						<AcademicSelect
							label="Department assessor"
							value={assignmentLecturerId}
							options={assignmentLecturers.map((lecturer) => ({
								value: String(lecturer.user_id),
								label: `${lecturer.full_name} · ${lecturer.email}`,
							}))}
							placeholder={selectedPlacement ? 'Select an assessor' : 'Select a placement first'}
							onChange={setAssignmentLecturerId}
						/>
						<AuthButton
							label="Add assessor"
							loading={actionLoading === 'assign_student'}
							onPress={() => void runAction('assign_student', {
								application_id: applicationId,
								lecturer_id: assignmentLecturerId,
							})}
						/>
						{overview.role === 'coordinator' ? (
							<>
								{selectedPlacement?.supervision_id ? (
									<>
										<Text style={academicStyles.note}>Choose a replacement assessor for this placement. Other assessor assignments remain active.</Text>
										<AuthButton
											label="Reassign primary assessor"
											loading={actionLoading === 'reassign_assessor'}
											onPress={() => void reassignAssessor()}
										/>
									</>
								) : <Text style={academicStyles.note}>Select a placement that already has an assessor assignment to reassign it.</Text>}
							</>
						) : null}
						{!placements.length ? <Text style={academicStyles.note}>There are no student-selected placements in a department. Link students to departments first.</Text> : null}
					</View>

					<SectionHeading title="Department staff" detail="All academic staff currently linked to departments." />
					{overview.staff.length ? (
						<View style={academicStyles.card}>
							<View style={academicStyles.list}>
								{overview.staff.map((staff) => (
									<View key={staff.user_id} style={academicStyles.listRow}>
										<Text style={academicStyles.listTitle}>{staff.full_name} · {staff.staff_type === 'coordinator' || staff.staff_type === 'faculty_supervisor' ? 'Department coordinator' : 'Assessor'}</Text>
										<Text style={academicStyles.listDetail}>{staff.department_name} · {staff.email}</Text>
									</View>
								))}
							</View>
						</View>
					) : (
						<EmptyState message="Academic staff will appear here after they are linked to a department." />
					)}

					<SectionHeading title="Registered students" detail="Department assignments and student profile status." navKey="students" />
					{overview.students.length ? (
						<View style={academicStyles.card}>
							<View style={academicStyles.list}>
								{overview.students.map((student) => (
									<StudentRow key={student.student_id} student={student} />
								))}
							</View>
						</View>
					) : (
						<EmptyState message="No student accounts were found." />
					)}

					<SectionHeading title="Selected placements" detail={overview.role === 'coordinator' ? 'Student-selected placements in your department.' : 'Student-selected placements across the institute.'} />
					{overview.placements?.length ? (
						<View style={academicStyles.card}>
							<View style={academicStyles.list}>
								{overview.placements.map((placement) => (
									<View key={placement.application_id} style={academicStyles.listRow}>
										<Text style={academicStyles.listTitle}>{placement.student_name} · {placement.internship_title}</Text>
										<Text style={academicStyles.listDetail}>{placement.department_name} · {placement.company_name}</Text>
										<Text style={academicStyles.listDetail}>{placement.lecturer_name ? `Assigned to ${placement.lecturer_name}` : 'Not yet assigned'}</Text>
									</View>
								))}
							</View>
						</View>
					) : (
						<EmptyState message="No accepted placements with an assigned department were found." />
					)}

					{overview.role === 'coordinator' ? (
						<>
							<SectionHeading title="Department sign-off" detail="Verify approved hours and both evaluation scores before final sign-off." />
							{overview.placements?.length ? (
								<View style={academicStyles.card}>
									<View style={academicStyles.list}>
										{overview.placements.map((placement) => (
											<View key={`signoff-${placement.application_id}`} style={academicStyles.listRow}>
												<Text style={academicStyles.listTitle}>{placement.student_name} · {placement.internship_title}</Text>
												<Text style={academicStyles.listDetail}>{placement.company_name} · Assessors: {placement.lecturer_name || 'Not assigned'}</Text>
												<Text style={academicStyles.listDetail}>
													{placement.approved_hours ?? 0}/{placement.required_hours ?? 480} approved hours · {placement.pending_logbooks ?? 0} pending logbooks
												</Text>
												<Text style={academicStyles.listDetail}>
													Workplace {placement.workplace_score == null ? 'not submitted' : `${placement.workplace_score}%`} · Assessor {placement.assessor_score == null ? 'not submitted' : `${placement.assessor_score}%`} · Status {placement.signoff_status || 'pending'}
												</Text>
												<AuthField label="Department comments" value={signoffComments[placement.application_id] ?? ''} onChangeText={(value) => setSignoffComments((current) => ({ ...current, [placement.application_id]: value }))} placeholder="Optional notes or required follow-up" multiline />
												<View style={styles.inlineActions}>
													<AuthButton label="Sign off" loading={actionLoading === `signoff-${placement.application_id}`} onPress={() => void signOff(placement.application_id, 'signed_off')} />
													<AuthButton label="Return for follow-up" loading={actionLoading === `signoff-${placement.application_id}`} onPress={() => void signOff(placement.application_id, 'returned')} />
												</View>
											</View>
										))}
									</View>
								</View>
							) : <EmptyState message="Student-selected placements will appear here for department review." />}
						</>
					) : null}

					<SectionHeading title={overview.role === 'coordinator' ? 'Export department grade sheet' : 'Export institute placement report'} detail="Download a CSV on web or share it from your mobile device." />
					<View style={academicStyles.card}>
						<AuthButton label="Export CSV" loading={actionLoading === 'export-report'} onPress={() => void exportDepartmentReport()} />
					</View>
				</>
			)}
		</DashboardFrame>
	);
}

const styles = {
	inlineActions: { flexDirection: 'row' as const, flexWrap: 'wrap' as const, gap: 8, marginTop: 8 },
};

function StudentRow({ student }: { student: AcademicStudent | AcademicPlacement }) {
	return (
		<View style={academicStyles.listRow}>
			<Text style={academicStyles.listTitle}>{student.student_name}</Text>
			<Text style={academicStyles.listDetail}>
				{student.student_number || 'No student number'} · {student.course_name || 'No course'}
			</Text>
			<Text style={academicStyles.listDetail}>{student.department_name || 'No department assigned'} · {student.student_email}</Text>
		</View>
	);
}
