import { useEffect, useState } from 'react';
import { Image, Pressable, Text, View } from 'react-native';
import { useRouter } from 'expo-router';

import { AcademicSelect, academicStyles, type AcademicOverview } from '@/components/academic-ui';
import { AuthButton, AuthField, AuthMessage } from '@/components/auth-ui';
import { DashboardFrame, DashboardLoadState, EmptyState, SectionHeading } from '@/components/dashboard-ui';
import { academicRequest, authRequest, backendAssetUrl, workflowRequest } from '@/lib/auth-api';

export default function AssessorDashboardScreen() {
	const router = useRouter();
	const [overview, setOverview] = useState<AcademicOverview | null>(null);
	const [loading, setLoading] = useState(true);
	const [refreshing, setRefreshing] = useState(false);
	const [saving, setSaving] = useState(false);
	const [error, setError] = useState('');
	const [notice, setNotice] = useState('');
	const [selectedSupervisionId, setSelectedSupervisionId] = useState('');
	const [scheduledAt, setScheduledAt] = useState('');
	const [visitMode, setVisitMode] = useState('onsite');
	const [meetingDetails, setMeetingDetails] = useState('');
	const [evaluationApplicationId, setEvaluationApplicationId] = useState('');
	const [scores, setScores] = useState({ punctuality: '3', technical_skills: '3', work_ethics: '3', teamwork: '3' });
	const [evaluationComments, setEvaluationComments] = useState('');
	const [reviewComments, setReviewComments] = useState<Record<number, string>>({});

	async function loadOverview() {
		setError('');
		try {
			setOverview(await academicRequest<AcademicOverview>('overview'));
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Assessor dashboard failed to load.');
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
				if (mounted) setError(requestError instanceof Error ? requestError.message : 'Assessor dashboard failed to load.');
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

	async function signOut() {
		try {
			await authRequest('logout', {});
		} finally {
			router.replace('/');
		}
	}

	async function scheduleVisit() {
		setError('');
		setNotice('');
		const visitDate = new Date(scheduledAt);
		if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(scheduledAt)
			|| Number.isNaN(visitDate.getTime())
			|| visitDate <= new Date()) {
			setError('Choose a valid future date and time for the supervision visit.');
			return;
		}
		setSaving(true);
		try {
			const result = await workflowRequest<{ status: 'success' | 'error'; message?: string }>(
				'schedule_visit',
				{
					supervision_id: selectedSupervisionId,
					scheduled_at: scheduledAt,
					visit_mode: visitMode,
					meeting_details: meetingDetails.trim(),
				},
			);
			setNotice(result.message ?? 'Visit scheduled.');
			setScheduledAt('');
			setMeetingDetails('');
			await loadOverview();
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Visit scheduling failed.');
		} finally {
			setSaving(false);
		}
	}

	async function submitEvaluation() {
		setError('');
		setNotice('');
		setSaving(true);
		try {
			const result = await workflowRequest<{ status: 'success' | 'error'; message?: string }>(
				'submit_evaluation',
				{
					application_id: evaluationApplicationId,
					punctuality: scores.punctuality,
					technical_skills: scores.technical_skills,
					work_ethics: scores.work_ethics,
					teamwork: scores.teamwork,
					comments: evaluationComments.trim(),
				},
			);
			setNotice(result.message ?? 'Assessment saved.');
			setEvaluationComments('');
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Assessment submission failed.');
		} finally {
			setSaving(false);
		}
	}

	async function reviewLogbook(logId: number, decision: 'approved' | 'rejected') {
		setError('');
		setNotice('');
		try {
			const result = await workflowRequest<{ status: 'success' | 'error'; message?: string }>(
				'review_logbook',
				{ log_id: String(logId), decision, comments: reviewComments[logId] ?? '' },
			);
			setNotice(result.message ?? 'Logbook review saved.');
			await loadOverview();
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Logbook review failed.');
		}
	}

	async function reviewAttendance(attendanceId: number, decision: 'verified' | 'rejected') {
		setError('');
		setNotice('');
		try {
			const result = await workflowRequest<{ status: 'success' | 'error'; message?: string }>(
				'review_attendance',
				{ attendance_id: String(attendanceId), decision, comments: reviewComments[attendanceId] ?? '' },
			);
			setNotice(result.message ?? 'Attendance review saved.');
			await loadOverview();
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Attendance review failed.');
		}
	}

	return (
		<DashboardFrame
			roleLabel="Academic assessor"
			name={overview?.user.full_name.split(' ')[0] ?? 'Assessor'}
			subtitle={overview?.department?.department_name ?? 'Your assigned students and placements.'}
			refreshing={refreshing}
			onRefresh={refreshDashboard}
			onSignOut={signOut}>
			{!overview || loading ? (
				<DashboardLoadState loading={loading} error={error} onRetry={refreshDashboard} />
			) : (
				<>
					{error ? <AuthMessage message={error} /> : null}
					{notice ? <AuthMessage message={notice} kind="success" /> : null}
					<SectionHeading title="My assigned students" detail={`${(overview.placements ?? []).length} accepted placement${(overview.placements ?? []).length === 1 ? '' : 's'} assigned to you.`} navKey="students" />
					{overview.placements?.length ? (
						<View style={academicStyles.card}>
							<View style={academicStyles.list}>
								{overview.placements.map((student) => (
									<View key={student.application_id} style={academicStyles.listRow}>
										<Text style={academicStyles.listTitle}>{student.student_name}</Text>
										<Text style={academicStyles.listDetail}>{student.student_number || 'No student number'} · {student.course_name || 'No course'}</Text>
										<Text style={academicStyles.listDetail}>{student.internship_title} · {student.company_name}</Text>
										<Text style={academicStyles.listDetail}>{student.student_email}</Text>
									</View>
								))}
							</View>
						</View>
					) : (
						<EmptyState message="You do not have any student placements assigned yet." />
					)}

					<SectionHeading title="Schedule supervision visit" detail="Set an on-site or virtual visit for one of your assigned placements." />
					<View style={academicStyles.card}>
						<AcademicSelect
							label="Assigned student placement"
							value={selectedSupervisionId}
							options={(overview.placements ?? [])
								.filter((placement) => placement.supervision_id)
								.map((placement) => ({
									value: String(placement.supervision_id),
									label: `${placement.student_name} · ${placement.company_name} · ${placement.internship_title}`,
								}))}
							placeholder="Select a placement"
							onChange={setSelectedSupervisionId}
						/>
						<AuthField label="Visit date and time" value={scheduledAt} onChangeText={setScheduledAt} placeholder="Future date: YYYY-MM-DDTHH:mm" />
						<AcademicSelect
							label="Visit mode"
							value={visitMode}
							options={[{ value: 'onsite', label: 'On site' }, { value: 'virtual', label: 'Virtual' }]}
							placeholder="Select visit mode"
							onChange={setVisitMode}
						/>
						{visitMode === 'virtual' ? (
							<AuthField label="Meeting link or details" value={meetingDetails} onChangeText={setMeetingDetails} placeholder="Meeting URL or instructions" />
						) : null}
						<AuthButton label="Schedule visit" loading={saving} onPress={() => void scheduleVisit()} />
					</View>

					<SectionHeading title="Scheduled visits" detail={`${overview.visits?.length ?? 0} supervision visit${overview.visits?.length === 1 ? '' : 's'}.`} navKey="visits" />
					{overview.visits?.length ? (
						<View style={academicStyles.card}>
							<View style={academicStyles.list}>
								{overview.visits.map((visit) => (
									<View key={visit.visit_id} style={academicStyles.listRow}>
										<Text style={academicStyles.listTitle}>{visit.student_name} · {visit.visit_mode}</Text>
										<Text style={academicStyles.listDetail}>{visit.company_name} · {visit.internship_title}</Text>
										<Text style={academicStyles.listDetail}>{visit.scheduled_at} · {visit.status}</Text>
										{visit.meeting_details ? <Text style={academicStyles.listDetail}>{visit.meeting_details}</Text> : null}
									</View>
								))}
							</View>
						</View>
					) : (
						<EmptyState message="Your scheduled visits will appear here." />
					)}

					<SectionHeading title="Attendance verification" detail="Review assigned students' daily check-ins and completed hours." />
					{overview.assessor_attendance?.length ? (
						<View style={academicStyles.card}>
							<View style={academicStyles.list}>
								{overview.assessor_attendance.map((record) => (
									<View key={record.attendance_id} style={academicStyles.listRow}>
										<Text style={academicStyles.listTitle}>{record.student_name} · {record.attendance_date}</Text>
										<Text style={academicStyles.listDetail}>{record.company_name} · {record.internship_title}</Text>
										<Text style={academicStyles.listDetail}>{record.check_in_at} · {record.check_out_at || 'Not checked out'} · {record.hours_worked ?? 0} hours</Text>
										<Text style={academicStyles.listDetail}>Workplace status: {record.status}{record.location_note ? ` · ${record.location_note}` : ''}</Text>
										{record.status === 'submitted' && record.check_out_at ? (
											<>
												<AuthField label="Feedback (required if rejected)" value={reviewComments[record.attendance_id] ?? ''} onChangeText={(value) => setReviewComments((current) => ({ ...current, [record.attendance_id]: value }))} placeholder="Explain any attendance issue" />
												<View style={styles.reviewActions}>
													<Pressable accessibilityRole="button" onPress={() => void reviewAttendance(record.attendance_id, 'verified')} style={styles.approveButton}><Text style={styles.actionText}>Verify</Text></Pressable>
													<Pressable accessibilityRole="button" onPress={() => void reviewAttendance(record.attendance_id, 'rejected')} style={styles.rejectButton}><Text style={styles.actionText}>Reject</Text></Pressable>
												</View>
											</>
										) : record.comments ? <Text style={academicStyles.listDetail}>Feedback: {record.comments}</Text> : null}
									</View>
								))}
							</View>
						</View>
					) : <EmptyState message="Assigned students' attendance will appear here." />}

					<SectionHeading title="Logbooks and evidence" detail="Review assigned students' weekly activities and submitted evidence photos." navKey="logbooks" />
					{overview.assessor_logbooks?.length ? (
						<View style={academicStyles.card}>
							<View style={academicStyles.list}>
								{overview.assessor_logbooks.map((entry) => (
									<View key={entry.log_id} style={academicStyles.listRow}>
										<Text style={academicStyles.listTitle}>{entry.student_name} · Week {entry.week_number} · {entry.status}</Text>
										<Text style={academicStyles.listDetail}>{entry.company_name} · {entry.hours_worked} hours · revision {entry.revision_number}</Text>
										<Text style={academicStyles.listDetail}>{entry.activity_details}</Text>
										<Image
											accessibilityLabel={`Evidence photo for ${entry.student_name}, week ${entry.week_number}`}
											source={{ uri: backendAssetUrl(entry.evidence_path) }}
											style={styles.evidenceImage}
											resizeMode="cover"
										/>
										{entry.status === 'pending' ? (
											<>
												<AuthField
													label="Coaching or revision feedback"
													value={reviewComments[entry.log_id] ?? ''}
													onChangeText={(value) => setReviewComments((current) => ({ ...current, [entry.log_id]: value }))}
													placeholder="Feedback for this student"
												/>
												<View style={styles.reviewActions}>
													<Pressable accessibilityRole="button" onPress={() => void reviewLogbook(entry.log_id, 'approved')} style={styles.approveButton}>
														<Text style={styles.actionText}>Approve</Text>
													</Pressable>
													<Pressable accessibilityRole="button" onPress={() => void reviewLogbook(entry.log_id, 'rejected')} style={styles.rejectButton}>
														<Text style={styles.actionText}>Request revision</Text>
													</Pressable>
												</View>
											</>
										) : entry.comments ? <Text style={academicStyles.listDetail}>Feedback: {entry.comments}</Text> : null}
									</View>
								))}
							</View>
						</View>
					) : (
						<EmptyState message="Logbooks for your assigned students will appear here." />
					)}

					<SectionHeading title="Academic field evaluation" detail="Submit the formal assessor score for one of your assigned placements." navKey="assessment" />
					<View style={academicStyles.card}>
						<AcademicSelect
							label="Assigned student placement"
							value={evaluationApplicationId}
							options={(overview.placements ?? []).map((placement) => ({
								value: String(placement.application_id),
								label: `${placement.student_name} · ${placement.company_name} · ${placement.internship_title}`,
							}))}
							placeholder="Select a placement"
							onChange={setEvaluationApplicationId}
						/>
						{([
							['punctuality', 'Punctuality'],
							['technical_skills', 'Trade and technical skills'],
							['work_ethics', 'Work ethics'],
							['teamwork', 'Teamwork'],
						] as const).map(([field, label]) => (
							<AuthField
								key={field}
								label={`${label} (1-5)`}
								value={scores[field]}
								onChangeText={(value) => setScores((current) => ({ ...current, [field]: value.replace(/\D/g, '').slice(0, 1) }))}
								placeholder="1 to 5"
								keyboardType="number-pad"
							/>
						))}
						<AuthField label="Assessment comments" value={evaluationComments} onChangeText={setEvaluationComments} placeholder="Curriculum alignment and supervision notes" />
						<AuthButton label="Submit academic evaluation" loading={saving} onPress={() => void submitEvaluation()} />
					</View>
				</>
			)}
		</DashboardFrame>
	);
}

const styles = {
	evidenceImage: { width: '100%' as const, height: 190, borderRadius: 8, marginTop: 10 },
	reviewActions: { flexDirection: 'row' as const, gap: 8, marginTop: 8 },
	approveButton: { backgroundColor: '#236942', paddingVertical: 8, paddingHorizontal: 12, borderRadius: 6 },
	rejectButton: { backgroundColor: '#a71d2a', paddingVertical: 8, paddingHorizontal: 12, borderRadius: 6 },
	actionText: { color: '#ffffff', fontWeight: '700' as const },
};
