import { useEffect, useState } from 'react';
import { Image, Pressable, StyleSheet, Text, View } from 'react-native';
import { useRouter } from 'expo-router';

import { AcademicSelect } from '@/components/academic-ui';
import {
	DashboardFrame,
	DashboardLoadState,
	EmptyState,
	MetricTile,
	SectionHeading,
	StatusBadge,
	dashboardColors,
	dashboardStyles,
} from '@/components/dashboard-ui';
import { AuthButton, AuthField, AuthMessage } from '@/components/auth-ui';
import { authRequest, backendAssetUrl, dashboardRequest, internshipRequest, workflowRequest } from '@/lib/auth-api';

type EmployerDashboardData = {
	status: 'success';
	role: 'employer';
	user: { full_name: string };
	company: { company_name: string; industry: string; address: string; verification_status: string };
	stats: {
		positions: number;
		open_positions: number;
		applications: number;
		pending_applications: number;
		accepted_applications: number;
	};
	applicants: {
		application_id: number;
		status: string;
		applied_at: string;
		selected_at: string | null;
		employer_comments: string | null;
		student_name: string;
		course_name: string | null;
		internship_title: string;
	}[];
	positions: {
		internship_id: number;
		title: string;
		location: string;
		deadline: string;
		applicant_count: number;
	}[];
	attendance: {
		attendance_id: number;
		application_id: number;
		attendance_date: string;
		check_in_at: string;
		check_out_at: string | null;
		hours_worked: number | null;
		status: string;
		location_note: string | null;
		comments: string | null;
		student_name: string;
		company_name: string;
		internship_title: string;
	}[];
	logbooks: {
		log_id: number;
		application_id: number;
		week_number: number;
		activity_details: string;
		hours_worked: number;
		evidence_path: string;
		revision_number: number;
		status: string;
		submitted_at: string;
		comments: string | null;
		student_name: string;
		internship_title: string;
	}[];
	evaluations: {
		application_id: number;
		punctuality: number;
		technical_skills: number;
		work_ethics: number;
		teamwork: number;
		total_score: number;
		percentage: number;
		comments: string | null;
		student_name: string;
		internship_title: string;
	}[];
};

function formatDate(value: string) {
	const date = new Date(`${value.slice(0, 10)}T00:00:00`);
	return Number.isNaN(date.getTime()) ? value : date.toLocaleDateString();
}

export default function EmployerDashboardScreen() {
	const router = useRouter();
	const [data, setData] = useState<EmployerDashboardData | null>(null);
	const [loading, setLoading] = useState(true);
	const [refreshing, setRefreshing] = useState(false);
	const [error, setError] = useState('');
	const [notice, setNotice] = useState('');
	const [saving, setSaving] = useState(false);
	const [internshipTitle, setInternshipTitle] = useState('');
	const [internshipDescription, setInternshipDescription] = useState('');
	const [internshipLocation, setInternshipLocation] = useState('');
	const [internshipDeadline, setInternshipDeadline] = useState('');
	const [evaluationApplicationId, setEvaluationApplicationId] = useState('');
	const [scores, setScores] = useState({ punctuality: '3', technical_skills: '3', work_ethics: '3', teamwork: '3' });
	const [evaluationComments, setEvaluationComments] = useState('');
	const [reviewComments, setReviewComments] = useState<Record<number, string>>({});

	useEffect(() => {
		let mounted = true;
		dashboardRequest<EmployerDashboardData>()
			.then((result) => {
				if (mounted) setData(result);
			})
			.catch((requestError: unknown) => {
				if (mounted) setError(requestError instanceof Error ? requestError.message : 'Dashboard failed to load.');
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
		setError('');
		try {
			setData(await dashboardRequest<EmployerDashboardData>());
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Dashboard failed to load.');
		} finally {
			setRefreshing(false);
			setLoading(false);
		}
	}

	async function signOut() {
		try {
			await authRequest('logout', {});
		} finally {
			router.replace('/');
		}
	}

	async function reviewApplication(applicationId: number, decision: 'accepted' | 'rejected') {
		setError('');
		setNotice('');
		try {
			const result = await workflowRequest<{ status: 'success' | 'error'; message?: string }>(
				'review_application',
				{ application_id: String(applicationId), decision, comments: reviewComments[applicationId] ?? '' },
			);
			setNotice(result.message ?? 'Application reviewed.');
			await refreshDashboard();
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Application review failed.');
		}
	}

	async function postInternship() {
		setError('');
		setNotice('');
		setSaving(true);
		try {
			const result = await internshipRequest<{ message?: string }>('post_internship_api.php', {
				title: internshipTitle.trim(),
				description: internshipDescription.trim(),
				location: internshipLocation.trim(),
				deadline: internshipDeadline.trim(),
			});
			setNotice(result.message ?? 'Internship opening posted.');
			setInternshipTitle('');
			setInternshipDescription('');
			setInternshipLocation('');
			setInternshipDeadline('');
			await refreshDashboard();
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Internship posting failed.');
		} finally {
			setSaving(false);
		}
	}

	async function reviewRecord(
		action: 'review_logbook' | 'review_attendance',
		recordId: number,
		decision: 'approved' | 'rejected' | 'verified',
	) {
		setError('');
		setNotice('');
		const key = action === 'review_logbook' ? 'log_id' : 'attendance_id';
		try {
			const result = await workflowRequest<{ status: 'success' | 'error'; message?: string }>(action, {
				[key]: String(recordId),
				decision,
				comments: reviewComments[recordId] ?? '',
			});
			setNotice(result.message ?? 'Review saved.');
			setReviewComments((current) => ({ ...current, [recordId]: '' }));
			await refreshDashboard();
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Review could not be saved.');
		}
	}

	async function submitEvaluation() {
		setError('');
		setNotice('');
		setSaving(true);
		try {
			const result = await workflowRequest<{ status: 'success' | 'error'; message?: string }>('submit_evaluation', {
				application_id: evaluationApplicationId,
				punctuality: scores.punctuality,
				technical_skills: scores.technical_skills,
				work_ethics: scores.work_ethics,
				teamwork: scores.teamwork,
				comments: evaluationComments.trim(),
			});
			setNotice(result.message ?? 'Workplace evaluation saved.');
			setEvaluationComments('');
			await refreshDashboard();
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Evaluation submission failed.');
		} finally {
			setSaving(false);
		}
	}

	const displayName = data?.user.full_name.split(' ')[0] ?? 'Supervisor';
	const selectedApplicants = data?.applicants.filter(
		(applicant) => applicant.status === 'accepted' && applicant.selected_at,
	) ?? [];

	return (
		<DashboardFrame
			roleLabel="Workplace supervisor"
			name={displayName}
			subtitle="Track internship openings and see the latest student applications."
			refreshing={refreshing}
			onRefresh={refreshDashboard}
			onSignOut={signOut}>
			{!data || loading ? (
				<DashboardLoadState loading={loading} error={error} onRetry={refreshDashboard} />
			) : (
				<>
					{error ? <DashboardLoadState loading={false} error={error} onRetry={refreshDashboard} /> : null}
					<View style={styles.companyPanel}>
						<Text style={styles.companyKicker}>WORKPLACE PROFILE</Text>
						<Text style={styles.companyName}>{data.company.company_name}</Text>
						<Text style={styles.companyStatus}>Verification: {data.company.verification_status}</Text>
						<Text style={dashboardStyles.profileLine}>
							{data.company.industry || 'Industry not listed'}
							{data.company.address ? `  /  ${data.company.address}` : ''}
						</Text>
					</View>

					<SectionHeading title="Hiring overview" detail="A snapshot of your internship pipeline." navKey="overview" />
					<View style={dashboardStyles.metrics}>
						<MetricTile label="Open positions" value={data.stats.open_positions} detail={`of ${data.stats.positions} posted`} />
						<MetricTile label="Applicants" value={data.stats.applications} detail="all applications" />
						<MetricTile label="To review" value={data.stats.pending_applications} detail="awaiting a decision" />
						<MetricTile label="Accepted" value={data.stats.accepted_applications} detail="student placements" />
					</View>

					<SectionHeading title="Recent applicants" detail="Newest applications across your openings." />
					{notice ? <Text style={styles.notice}>{notice}</Text> : null}
					{error ? <Text style={styles.error}>{error}</Text> : null}
					{notice ? <AuthMessage message={notice} kind="success" /> : null}

					<SectionHeading title="Post an internship opening" detail={data.company.verification_status === 'verified' ? 'Verified host organizations can publish opportunities for students.' : 'The organization must be verified before an opening can be posted.'} />
					<View style={dashboardStyles.row}>
						<AuthField label="Position title" value={internshipTitle} onChangeText={setInternshipTitle} placeholder="e.g. Electrical installation trainee" />
						<AuthField label="Description and requirements" value={internshipDescription} onChangeText={setInternshipDescription} placeholder="Describe tasks, skills, and who can apply" multiline />
						<AuthField label="Work location" value={internshipLocation} onChangeText={setInternshipLocation} placeholder="Town or site" />
						<AuthField label="Application deadline (YYYY-MM-DD)" value={internshipDeadline} onChangeText={setInternshipDeadline} placeholder="Leave blank for 30 days from today" />
						<AuthButton label="Post opening" loading={saving} onPress={() => void postInternship()} />
					</View>
					{data.applicants.length === 0 ? (
						<EmptyState message="No student applications have arrived yet." />
					) : (
						<View style={dashboardStyles.list}>
							{data.applicants.map((applicant) => (
								<View key={applicant.application_id} style={dashboardStyles.row}>
									<View style={dashboardStyles.rowTop}>
										<Text style={dashboardStyles.rowTitle}>{applicant.student_name}</Text>
										<StatusBadge status={applicant.status} />
									</View>
									<Text style={dashboardStyles.rowMeta}>
										{applicant.internship_title}  /  {applicant.course_name || 'Course not provided'}
									</Text>
									<Text style={dashboardStyles.rowFoot}>Applied {formatDate(applicant.applied_at)}</Text>
									{applicant.status === 'pending' ? (
										<View style={styles.actions}>
											<AuthField label="Decision comments (optional)" value={reviewComments[applicant.application_id] ?? ''} onChangeText={(value) => setReviewComments((current) => ({ ...current, [applicant.application_id]: value }))} placeholder="Add feedback for the student" />
											<Pressable accessibilityRole="button" onPress={() => void reviewApplication(applicant.application_id, 'accepted')} style={styles.actionButton}>
												<Text style={styles.actionText}>Approve</Text>
											</Pressable>
											<Pressable accessibilityRole="button" onPress={() => void reviewApplication(applicant.application_id, 'rejected')} style={[styles.actionButton, styles.rejectButton]}>
												<Text style={styles.actionText}>Decline</Text>
											</Pressable>
										</View>
									) : null}
								</View>
							))}
						</View>
					)}

					<SectionHeading title="Your openings" detail="Posted internships and applicant totals." navKey="openings" />
					{data.positions.length === 0 ? (
						<EmptyState message="Your posted internships will appear here." />
					) : (
						<View style={dashboardStyles.list}>
							{data.positions.map((position) => (
								<View key={position.internship_id} style={dashboardStyles.row}>
									<Text style={dashboardStyles.rowTitle}>{position.title}</Text>
									<Text style={dashboardStyles.rowMeta}>{position.location}</Text>
									<Text style={dashboardStyles.rowFoot}>
										{position.applicant_count} applicants  /  Deadline {formatDate(position.deadline)}
									</Text>
								</View>
							))}
						</View>
					)}

					<SectionHeading title="Selected interns" detail="Host-approved applications selected by students." navKey="interns" />
					{selectedApplicants.length ? (
						<View style={dashboardStyles.list}>
							{selectedApplicants.map((applicant) => (
								<View key={applicant.application_id} style={dashboardStyles.row}>
									<Text style={dashboardStyles.rowTitle}>{applicant.student_name} · {applicant.internship_title}</Text>
									<Text style={dashboardStyles.rowMeta}>{applicant.course_name || 'Course not provided'}</Text>
									{applicant.employer_comments ? <Text style={dashboardStyles.rowFoot}>Your decision: {applicant.employer_comments}</Text> : null}
								</View>
							))}
						</View>
					) : <EmptyState message="Students' selected placements will appear here." />}

					<SectionHeading title="Verify attendance" detail="Review daily check-outs and hours for selected interns." navKey="reviews" />
					{data.attendance.length ? (
						<View style={dashboardStyles.list}>
							{data.attendance.map((record) => (
								<View key={record.attendance_id} style={dashboardStyles.row}>
									<View style={dashboardStyles.rowTop}>
										<Text style={dashboardStyles.rowTitle}>{record.student_name} · {record.attendance_date}</Text>
										<StatusBadge status={record.status} />
									</View>
									<Text style={dashboardStyles.rowMeta}>{record.internship_title} · {record.hours_worked ?? 'Open check-in'} hours</Text>
									<Text style={dashboardStyles.rowFoot}>{record.check_in_at} · {record.check_out_at || 'Not checked out'}</Text>
									{record.status === 'submitted' && record.check_out_at ? (
										<>
											<AuthField label="Feedback (required if rejected)" value={reviewComments[record.attendance_id] ?? ''} onChangeText={(value) => setReviewComments((current) => ({ ...current, [record.attendance_id]: value }))} placeholder="Explain any attendance issue" />
											<View style={styles.actions}>
												<Pressable accessibilityRole="button" onPress={() => void reviewRecord('review_attendance', record.attendance_id, 'verified')} style={styles.actionButton}><Text style={styles.actionText}>Verify</Text></Pressable>
												<Pressable accessibilityRole="button" onPress={() => void reviewRecord('review_attendance', record.attendance_id, 'rejected')} style={[styles.actionButton, styles.rejectButton]}><Text style={styles.actionText}>Reject</Text></Pressable>
											</View>
										</>
									) : record.comments ? <Text style={dashboardStyles.rowFoot}>Feedback: {record.comments}</Text> : null}
								</View>
							))}
						</View>
					) : <EmptyState message="No attendance records have been submitted." />}

					<SectionHeading title="Review weekly logbooks" detail="Inspect the activity description and evidence before approving or requesting a revision." />
					{data.logbooks.length ? (
						<View style={dashboardStyles.list}>
							{data.logbooks.map((entry) => (
								<View key={entry.log_id} style={dashboardStyles.row}>
									<View style={dashboardStyles.rowTop}>
										<Text style={dashboardStyles.rowTitle}>{entry.student_name} · Week {entry.week_number}</Text>
										<StatusBadge status={entry.status} />
									</View>
									<Text style={dashboardStyles.rowMeta}>{entry.internship_title} · {entry.hours_worked} hours · Revision {entry.revision_number}</Text>
									<Text style={dashboardStyles.rowMeta}>{entry.activity_details}</Text>
									<Image source={{ uri: backendAssetUrl(entry.evidence_path) }} style={styles.evidenceImage} />
									{entry.status === 'pending' ? (
										<>
											<AuthField label="Feedback (required if rejected)" value={reviewComments[entry.log_id] ?? ''} onChangeText={(value) => setReviewComments((current) => ({ ...current, [entry.log_id]: value }))} placeholder="Coaching notes or requested changes" multiline />
											<View style={styles.actions}>
												<Pressable accessibilityRole="button" onPress={() => void reviewRecord('review_logbook', entry.log_id, 'approved')} style={styles.actionButton}><Text style={styles.actionText}>Approve</Text></Pressable>
												<Pressable accessibilityRole="button" onPress={() => void reviewRecord('review_logbook', entry.log_id, 'rejected')} style={[styles.actionButton, styles.rejectButton]}><Text style={styles.actionText}>Request revision</Text></Pressable>
											</View>
										</>
									) : entry.comments ? <Text style={dashboardStyles.rowFoot}>Feedback: {entry.comments}</Text> : null}
								</View>
							))}
						</View>
					) : <EmptyState message="No weekly logbooks have been submitted." />}

					<SectionHeading title="Workplace evaluation" detail="Score a student after placement selection." />
					<View style={dashboardStyles.row}>
						<AcademicSelect
							label="Selected intern"
							value={evaluationApplicationId}
							options={selectedApplicants.map((applicant) => ({ value: String(applicant.application_id), label: `${applicant.student_name} · ${applicant.internship_title}` }))}
							placeholder="Choose an intern"
							onChange={setEvaluationApplicationId}
						/>
						{([
							['punctuality', 'Punctuality'],
							['technical_skills', 'Technical and trade skills'],
							['work_ethics', 'Work ethics'],
							['teamwork', 'Teamwork'],
						] as const).map(([field, label]) => (
							<AuthField key={field} label={`${label} (1-5)`} value={scores[field]} onChangeText={(value) => setScores((current) => ({ ...current, [field]: value.replace(/\D/g, '').slice(0, 1) }))} placeholder="1 to 5" keyboardType="number-pad" />
						))}
						<AuthField label="Coaching comments" value={evaluationComments} onChangeText={setEvaluationComments} placeholder="Strengths and areas for growth" multiline />
						<AuthButton label="Submit workplace evaluation" loading={saving} onPress={() => void submitEvaluation()} />
					</View>

					<SectionHeading title="Submitted workplace evaluations" detail="Previously submitted scores." />
					{data.evaluations.length ? (
						<View style={dashboardStyles.list}>
							{data.evaluations.map((evaluation) => (
								<View key={evaluation.application_id} style={dashboardStyles.row}>
									<Text style={dashboardStyles.rowTitle}>{evaluation.student_name} · {evaluation.internship_title}</Text>
									<Text style={dashboardStyles.rowMeta}>{evaluation.total_score}/20 · {evaluation.percentage}%</Text>
									{evaluation.comments ? <Text style={dashboardStyles.rowFoot}>{evaluation.comments}</Text> : null}
								</View>
							))}
						</View>
					) : <EmptyState message="No workplace evaluations have been submitted." />}
				</>
			)}
		</DashboardFrame>
	);
}

const styles = StyleSheet.create({
	companyPanel: {
		padding: 17,
		borderRadius: 7,
		backgroundColor: dashboardColors.deepRed,
	},
	companyKicker: {
		color: '#e7cc7a',
		fontSize: 9,
		fontWeight: '800',
		letterSpacing: 0.9,
	},
	companyName: {
		marginTop: 8,
		color: '#ffffff',
		fontSize: 18,
		fontWeight: '700',
	},
	companyStatus: { marginTop: 7, color: '#ffffff', fontSize: 12, textTransform: 'capitalize' },
	actions: { flexDirection: 'row', gap: 8, marginTop: 10 },
	evidenceImage: { width: '100%', height: 190, borderRadius: 8, marginTop: 10 },
	actionButton: { backgroundColor: '#236942', paddingVertical: 8, paddingHorizontal: 12, borderRadius: 6 },
	rejectButton: { backgroundColor: '#a71d2a' },
	actionText: { color: '#ffffff', fontWeight: '700' },
	notice: { color: '#236942', marginBottom: 8 },
	error: { color: '#a71d2a', marginBottom: 8 },
});