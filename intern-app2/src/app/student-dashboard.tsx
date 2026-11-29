import { useEffect, useState } from 'react';
import { useRouter } from 'expo-router';
import { Image, Pressable, StyleSheet, Text, View } from 'react-native';
import * as ImagePicker from 'expo-image-picker';
import { AuthButton, AuthField } from '@/components/auth-ui';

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
import {
	authRequest,
	dashboardRequest,
	internshipRequest,
	workflowRequest,
	workflowUploadRequest,
	type WorkflowEvidence,
} from '@/lib/auth-api';

type StudentDashboardData = {
	status: 'success';
	role: 'student';
	user: {
		full_name: string;
		student_number: string;
		course_name: string;
		required_hours: number;
	};
	stats: {
		applications: number;
		pending_applications: number;
		accepted_applications: number;
		rejected_applications: number;
		logbooks: number;
		pending_logbooks: number;
		approved_logbooks: number;
		approved_hours: number;
	};
	applications: {
		application_id: number;
		status: string;
		applied_at: string;
		selected_at: string | null;
		internship_title: string;
		location: string;
		company_name: string;
		employer_comments: string | null;
	}[];
	evaluations: {
		evaluation_id: number;
		evaluator_type: string;
		punctuality: number;
		technical_skills: number;
		work_ethics: number;
		teamwork: number;
		total_score: number;
		percentage: number;
		comments: string | null;
		evaluated_at: string;
		evaluator_name: string;
	}[];
	visits: {
		visit_id: number;
		scheduled_at: string;
		visit_mode: string;
		meeting_details: string | null;
		status: string;
		assessor_name: string;
		company_name: string;
		internship_title: string;
	}[];
	attendance: {
		attendance_id: number;
		attendance_date: string;
		check_in_at: string;
		check_out_at: string | null;
		hours_worked: number | null;
		status: string;
		comments: string | null;
	}[];
	active_placement: {
		application_id: number;
		internship_title: string;
		company_name: string;
		location: string;
		checked_in: number;
	} | null;
	logbooks: {
		log_id: number;
		week_number: number;
		activity_details: string;
		hours_worked: number;
		status: string;
		submitted_at: string;
		comments: string | null;
		evidence_path: string;
		revision_number: number;
	}[];
};

type InternshipOpportunity = {
	internship_id: number;
	title: string;
	description: string;
	location: string;
	deadline: string;
	company_name: string;
	industry: string;
	applied: number;
};

function formatDate(value: string) {
	const date = new Date(value.replace(' ', 'T'));
	return Number.isNaN(date.getTime()) ? value : date.toLocaleDateString();
}

export default function StudentDashboardScreen() {
	const router = useRouter();
	const [data, setData] = useState<StudentDashboardData | null>(null);
	const [loading, setLoading] = useState(true);
	const [refreshing, setRefreshing] = useState(false);
	const [error, setError] = useState('');
	const [notice, setNotice] = useState('');
	const [opportunities, setOpportunities] = useState<InternshipOpportunity[]>([]);
	const [logbookWeek, setLogbookWeek] = useState('');
	const [logbookHours, setLogbookHours] = useState('');
	const [logbookActivities, setLogbookActivities] = useState('');
	const [evidence, setEvidence] = useState<WorkflowEvidence | null>(null);
	const [saving, setSaving] = useState(false);

	useEffect(() => {
		let mounted = true;
		Promise.all([
			dashboardRequest<StudentDashboardData>(),
			internshipRequest<{ data: InternshipOpportunity[] }>('get_internships_api.php'),
		])
			.then(([dashboard, listing]) => {
				if (mounted) {
					setData(dashboard);
					setOpportunities(listing.data);
				}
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
			const [dashboard, listing] = await Promise.all([
				dashboardRequest<StudentDashboardData>(),
				internshipRequest<{ data: InternshipOpportunity[] }>('get_internships_api.php'),
			]);
			setData(dashboard);
			setOpportunities(listing.data);
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Dashboard failed to load.');
		} finally {
			setRefreshing(false);
			setLoading(false);
		}
	}

	async function signOut() {
		await authRequest('logout', {}).catch(() => undefined);
		router.replace('/');
	}

	async function runWorkflow(action: 'select_placement' | 'check_in' | 'check_out', applicationId: number) {
		setError('');
		setNotice('');
		try {
			const result = await workflowRequest<{ status: 'success' | 'error'; message?: string }>(
				action,
				{ application_id: String(applicationId) },
			);
			setNotice(result.message ?? 'Saved.');
			await refreshDashboard();
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'The requested action failed.');
		}
	}

	async function applyForInternship(internshipId: number) {
		setError('');
		setNotice('');
		try {
			const result = await internshipRequest<{ message?: string }>(
				'get_internships_api.php',
				{ internship_id: String(internshipId) },
			);
			setNotice(result.message ?? 'Application submitted.');
			await refreshDashboard();
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Application could not be submitted.');
		}
	}

	async function chooseEvidence() {
		setError('');
		const permission = await ImagePicker.requestMediaLibraryPermissionsAsync();
		if (!permission.granted) {
			setError('Allow photo-library access to attach logbook evidence.');
			return;
		}
		const result = await ImagePicker.launchImageLibraryAsync({
			mediaTypes: ['images'],
			allowsEditing: true,
			quality: 0.8,
		});
		if (result.canceled) return;
		const asset = result.assets[0];
		if (!asset) {
			setError('No photo was selected.');
			return;
		}
		setEvidence({
			uri: asset.uri,
			name: asset.fileName || `logbook-evidence-${Date.now()}.jpg`,
			type: asset.mimeType || 'image/jpeg',
			file: asset.file,
		});
	}

	async function submitLogbook() {
		if (!activePlacement || !evidence) {
			setError('Select your placement and attach an evidence photo before submitting.');
			return;
		}
		setError('');
		setNotice('');
		setSaving(true);
		try {
			const result = await workflowUploadRequest(
				'submit_logbook',
				{
					application_id: String(activePlacement.application_id),
					week_number: logbookWeek,
					hours_worked: logbookHours,
					activity_details: logbookActivities.trim(),
				},
				evidence,
			);
			setNotice(result.message ?? 'Logbook submitted for review.');
			setLogbookWeek('');
			setLogbookHours('');
			setLogbookActivities('');
			setEvidence(null);
			await refreshDashboard();
		} catch (requestError) {
			setError(requestError instanceof Error ? requestError.message : 'Logbook submission failed.');
		} finally {
			setSaving(false);
		}
	}

	const displayName = data?.user.full_name.split(' ')[0] ?? 'Student';
	const approvedApplications = data?.applications.filter((application) => application.status === 'accepted') ?? [];
	const activePlacement = data?.active_placement;
	const progressPercent = data?.user.required_hours
		? Math.min(100, Math.round((data.stats.approved_hours / data.user.required_hours) * 100))
		: 0;

	return (
		<DashboardFrame
			roleLabel="Student workspace"
			name={displayName}
			subtitle="Your placement progress, applications, and weekly logbook at a glance."
			refreshing={refreshing}
			onRefresh={refreshDashboard}
			onSignOut={signOut}>
			{!data || loading ? (
				<DashboardLoadState loading={loading} error={error} onRetry={refreshDashboard} />
			) : (
				<>
					{error ? <DashboardLoadState loading={false} error={error} onRetry={refreshDashboard} /> : null}
					<View style={styles.profilePanel}>
						<Text style={styles.profileKicker}>STUDENT PROFILE</Text>
						<Text style={styles.profileName}>{data.user.full_name}</Text>
						<Text style={dashboardStyles.profileLine}>
							{data.user.student_number || 'Student number not added'}
							{data.user.course_name ? `  /  ${data.user.course_name}` : ''}
						</Text>
					</View>

					<SectionHeading title="Application overview" detail="The latest view of your placement search." navKey="overview" />
					<View style={dashboardStyles.metrics}>
						<MetricTile label="Applications" value={data.stats.applications} detail="submitted" />
						<MetricTile label="Awaiting review" value={data.stats.pending_applications} detail="pending" />
						<MetricTile label="Accepted" value={data.stats.accepted_applications} detail="placements" />
						<MetricTile label="Logbooks" value={data.stats.logbooks} detail={`${data.stats.pending_logbooks} awaiting review`} />
						<MetricTile label="Approved hours" value={data.stats.approved_hours} detail={`${progressPercent}% of ${data.user.required_hours} required`} />
					</View>
					{notice ? <Text style={styles.notice}>{notice}</Text> : null}
					{error ? <Text style={styles.error}>{error}</Text> : null}
					<SectionHeading title="Find an internship" detail="Apply to multiple suitable openings at verified host organizations." navKey="placements" />
					{opportunities.length ? (
						<View style={dashboardStyles.list}>
							{opportunities.map((opportunity) => (
								<View key={opportunity.internship_id} style={dashboardStyles.row}>
									<Text style={dashboardStyles.rowTitle}>{opportunity.title} · {opportunity.company_name}</Text>
									<Text style={dashboardStyles.rowMeta}>{opportunity.industry} · {opportunity.location}</Text>
									<Text style={dashboardStyles.rowMeta}>{opportunity.description}</Text>
									<Text style={dashboardStyles.rowFoot}>Apply by {formatDate(opportunity.deadline)}</Text>
									{opportunity.applied ? <StatusBadge status="applied" /> : (
										<Pressable accessibilityRole="button" onPress={() => void applyForInternship(opportunity.internship_id)} style={styles.actionButton}>
											<Text style={styles.actionText}>Apply</Text>
										</Pressable>
									)}
								</View>
							))}
						</View>
					) : <EmptyState message="No open internships at verified hosts right now." />}

					<SectionHeading title="Choose your placement" detail="Only host-approved applications can be selected. Your coordinator sees the selected placement." />
					{approvedApplications.length === 0 ? (
						<EmptyState message="Your host-approved applications will appear here." />
					) : (
						<View style={dashboardStyles.list}>
							{approvedApplications.map((application) => (
								<View key={application.application_id} style={dashboardStyles.row}>
									<Text style={dashboardStyles.rowTitle}>{application.internship_title} · {application.company_name}</Text>
									{application.selected_at ? (
										<Text style={dashboardStyles.rowFoot}>Your selected placement</Text>
									) : (
										<Pressable
											accessibilityRole="button"
											onPress={() => void runWorkflow('select_placement', application.application_id)}
											style={styles.actionButton}>
											<Text style={styles.actionText}>Choose this placement</Text>
										</Pressable>
									)}
								</View>
							))}
						</View>
					)}

					{activePlacement ? (
						<>
							<SectionHeading title="Daily attendance" detail={`${activePlacement.company_name} · ${activePlacement.internship_title}`} />
							<View style={dashboardStyles.row}>
								<Text style={dashboardStyles.rowMeta}>{activePlacement.checked_in ? 'You are currently checked in.' : 'Record your daily workplace attendance.'}</Text>
								<Text style={dashboardStyles.rowFoot}>{activePlacement.location}</Text>
								<Pressable
									accessibilityRole="button"
									onPress={() => void runWorkflow(activePlacement.checked_in ? 'check_out' : 'check_in', activePlacement.application_id)}
									style={styles.actionButton}>
									<Text style={styles.actionText}>{activePlacement.checked_in ? 'Check out' : 'Check in'}</Text>
								</Pressable>
							</View>
						</>
					) : null}

					<SectionHeading title="Recent applications" detail="Application decisions from workplace supervisors." navKey="progress" />
					{data.applications.length === 0 ? (
						<EmptyState message="No applications yet. New applications will appear here." />
					) : (
						<View style={dashboardStyles.list}>
							{data.applications.map((application) => (
								<View key={application.application_id} style={dashboardStyles.row}>
									<View style={dashboardStyles.rowTop}>
										<Text style={dashboardStyles.rowTitle}>{application.internship_title}</Text>
										<StatusBadge status={application.status} />
									</View>
									<Text style={dashboardStyles.rowMeta}>
										{application.company_name}  /  {application.location}
									</Text>
									<Text style={dashboardStyles.rowFoot}>Applied {formatDate(application.applied_at)}</Text>
								</View>
							))}
						</View>
					)}

					<SectionHeading title="Weekly logbook" detail="Your latest submitted field notes." />
					{data.logbooks.length === 0 ? (
						<EmptyState message="Your submitted weekly activities will show here." />
					) : (
						<View style={dashboardStyles.list}>
							{data.logbooks.map((entry) => (
								<View key={entry.log_id} style={dashboardStyles.row}>
									<View style={dashboardStyles.rowTop}>
										<Text style={dashboardStyles.rowTitle}>Week {entry.week_number}</Text>
										<StatusBadge status={entry.status} />
									</View>
									<Text numberOfLines={2} style={dashboardStyles.rowMeta}>
										{entry.activity_details}
									</Text>
									<Text style={dashboardStyles.rowFoot}>
										{entry.hours_worked} hours / Revision {entry.revision_number} / Submitted {formatDate(entry.submitted_at)}
									</Text>
									{entry.comments ? <Text style={dashboardStyles.rowMeta}>Feedback: {entry.comments}</Text> : null}
								</View>
							))}
						</View>
					)}

					<SectionHeading title="Submit or revise weekly logbook" detail={activePlacement ? `${activePlacement.company_name} · ${activePlacement.internship_title}` : 'Choose a host-approved placement before submitting a logbook.'} navKey="logbook" />
					<View style={dashboardStyles.row}>
						<AuthField label="Week number" value={logbookWeek} onChangeText={(value) => setLogbookWeek(value.replace(/\D/g, '').slice(0, 2))} placeholder="1 to 52" keyboardType="number-pad" />
						<AuthField label="Hours worked this week" value={logbookHours} onChangeText={setLogbookHours} placeholder="For example, 40" keyboardType="decimal-pad" />
						<AuthField label="Activities and trade practices" value={logbookActivities} onChangeText={setLogbookActivities} placeholder="Describe tasks, skills practiced, and progress" multiline />
						<Pressable accessibilityRole="button" onPress={() => void chooseEvidence()} style={styles.secondaryButton}>
							<Text style={styles.actionText}>{evidence ? 'Change evidence photo' : 'Attach evidence photo'}</Text>
						</Pressable>
						{evidence ? <Image source={{ uri: evidence.uri }} style={styles.evidencePreview} /> : null}
						<AuthButton label="Submit logbook" loading={saving} onPress={() => void submitLogbook()} />
					</View>

					<SectionHeading title="Attendance history" detail="Workplace supervisors verify completed attendance." />
					{data.attendance.length ? (
						<View style={dashboardStyles.list}>
							{data.attendance.map((record) => (
								<View key={record.attendance_id} style={dashboardStyles.row}>
									<View style={dashboardStyles.rowTop}>
										<Text style={dashboardStyles.rowTitle}>{record.attendance_date}</Text>
										<StatusBadge status={record.status} />
									</View>
									<Text style={dashboardStyles.rowMeta}>Check-in {record.check_in_at} · Check-out {record.check_out_at || 'not checked out'}</Text>
									<Text style={dashboardStyles.rowFoot}>{record.hours_worked ?? 0} hours {record.comments ? `· ${record.comments}` : ''}</Text>
								</View>
							))}
						</View>
					) : <EmptyState message="Your daily attendance records will appear here." />}

					<SectionHeading title="Assessor visits" detail="Upcoming and completed on-site or virtual supervision visits." />
					{data.visits.length ? (
						<View style={dashboardStyles.list}>
							{data.visits.map((visit) => (
								<View key={visit.visit_id} style={dashboardStyles.row}>
									<View style={dashboardStyles.rowTop}>
										<Text style={dashboardStyles.rowTitle}>{visit.internship_title}</Text>
										<StatusBadge status={visit.status} />
									</View>
									<Text style={dashboardStyles.rowMeta}>{visit.company_name} · {visit.assessor_name}</Text>
									<Text style={dashboardStyles.rowFoot}>{visit.scheduled_at} · {visit.visit_mode}{visit.meeting_details ? ` · ${visit.meeting_details}` : ''}</Text>
								</View>
							))}
						</View>
					) : <EmptyState message="No assessor visits have been scheduled yet." />}

					<SectionHeading title="Workplace and assessor feedback" detail="Review submitted scores and coaching notes." />
					{data.evaluations.length ? (
						<View style={dashboardStyles.list}>
							{data.evaluations.map((evaluation) => (
								<View key={evaluation.evaluation_id} style={dashboardStyles.row}>
									<View style={dashboardStyles.rowTop}>
										<Text style={dashboardStyles.rowTitle}>{evaluation.evaluator_type === 'employer' ? 'Workplace supervisor' : 'Assessor'}</Text>
										<Text style={dashboardStyles.rowTitle}>{evaluation.percentage}%</Text>
									</View>
									<Text style={dashboardStyles.rowMeta}>Punctuality {evaluation.punctuality}/5 · Technical {evaluation.technical_skills}/5 · Work ethics {evaluation.work_ethics}/5 · Teamwork {evaluation.teamwork}/5</Text>
									<Text style={dashboardStyles.rowFoot}>Feedback by {evaluation.evaluator_name}: {evaluation.comments || 'No comments provided.'}</Text>
								</View>
							))}
						</View>
					) : <EmptyState message="Evaluation feedback will appear after your supervisors submit it." />}
				</>
			)}
		</DashboardFrame>
	);
}

const styles = StyleSheet.create({
	profilePanel: {
		padding: 17,
		borderRadius: 7,
		backgroundColor: dashboardColors.deepRed,
	},
	profileKicker: {
		color: '#e7cc7a',
		fontSize: 9,
		fontWeight: '800',
		letterSpacing: 0.9,
	},
	profileName: {
		marginTop: 8,
		color: '#ffffff',
		fontSize: 18,
		fontWeight: '700',
	},
	actionButton: {
		alignSelf: 'flex-start',
		marginTop: 10,
		paddingVertical: 9,
		paddingHorizontal: 13,
		borderRadius: 7,
		backgroundColor: dashboardColors.deepRed,
	},
	actionText: { color: '#ffffff', fontWeight: '700' },
	secondaryButton: { alignSelf: 'flex-start', marginTop: 10, paddingVertical: 9, paddingHorizontal: 13, borderRadius: 7, backgroundColor: '#80592f' },
	evidencePreview: { width: '100%', height: 190, borderRadius: 8, marginTop: 10 },
	notice: { color: '#236942', marginBottom: 8 },
	error: { color: '#a71d2a', marginBottom: 8 },
});