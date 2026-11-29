import { useState } from 'react';
import { Modal, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';

import { dashboardColors } from '@/components/dashboard-ui';

export type AcademicDepartment = {
	department_id: number;
	department_name: string;
};

export type AcademicStaff = {
	user_id: number;
	full_name: string;
	email: string;
	department_id: number;
	department_name: string;
	staff_type: 'coordinator' | 'faculty_supervisor' | 'lecturer';
};

export type AcademicStudent = {
	student_id: number;
	student_name: string;
	student_email: string;
	student_number: string | null;
	course_name: string | null;
	department_id: number | null;
	department_name: string | null;
};

export type AcademicPlacement = AcademicStudent & {
	application_id: number;
	supervision_id?: number;
	internship_title: string;
	company_name: string;
	lecturer_id: number | null;
	lecturer_name: string | null;
	required_hours?: number;
	approved_hours?: number;
	pending_logbooks?: number;
	workplace_score?: number | null;
	assessor_score?: number | null;
	signoff_status?: 'signed_off' | 'returned' | null;
};

export type AcademicCompany = {
	company_id: number;
	company_name: string;
	industry: string;
	address: string | null;
	contact_email: string | null;
	verification_status: 'pending' | 'verified' | 'rejected';
};

export type AcademicOverview = {
	status: 'success' | 'error';
	message?: string;
	role: string;
	user: { full_name: string };
	department: AcademicDepartment | null;
	departments: AcademicDepartment[];
	staff: AcademicStaff[];
	unassigned_lecturers: { user_id: number; full_name: string; email: string }[];
	students: (AcademicStudent | AcademicPlacement)[];
	placements?: AcademicPlacement[];
	companies?: AcademicCompany[];
	department_reports?: {
		department_id: number;
		department_name: string;
		students: number;
		selected_placements: number;
		approved_hours: number;
		signed_off_students: number;
	}[];
	visits?: {
		visit_id: number;
		scheduled_at: string;
		visit_mode: 'onsite' | 'virtual';
		meeting_details: string | null;
		status: string;
		student_name: string;
		company_name: string;
		internship_title: string;
	}[];
	assessor_logbooks?: {
		log_id: number;
		application_id: number;
		week_number: number;
		activity_details: string;
		hours_worked: number;
		evidence_path: string;
		revision_number: number;
		status: string;
		comments: string | null;
		submitted_at: string;
		student_name: string;
		company_name: string;
	}[];
	assessor_attendance?: {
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
};

export type AcademicOption = {
	value: string;
	label: string;
};

export function AcademicSelect({
	label,
	value,
	options,
	placeholder,
	onChange,
}: {
	label: string;
	value: string;
	options: AcademicOption[];
	placeholder: string;
	onChange: (value: string) => void;
}) {
	const [open, setOpen] = useState(false);
	const selected = options.find((option) => option.value === value);

	return (
		<View style={styles.field}>
			<Text style={styles.label}>{label}</Text>
			<Pressable
				accessibilityRole="button"
				accessibilityLabel={`${label}: ${selected?.label ?? placeholder}`}
				onPress={() => setOpen(true)}
				style={({ pressed }) => [styles.selectButton, pressed && styles.pressed]}>
				<Text numberOfLines={2} style={selected ? styles.selectedText : styles.placeholder}>
					{selected?.label ?? placeholder}
				</Text>
				<Text style={styles.chevron}>⌄</Text>
			</Pressable>
			<Modal visible={open} transparent animationType="slide" onRequestClose={() => setOpen(false)}>
				<View style={styles.modalBackdrop}>
					<View style={styles.modalCard}>
						<View style={styles.modalHeader}>
							<Text style={styles.modalTitle}>{label}</Text>
							<Pressable accessibilityRole="button" onPress={() => setOpen(false)} hitSlop={10}>
								<Text style={styles.closeText}>Close</Text>
							</Pressable>
						</View>
						<ScrollView style={styles.options}>
							{options.length ? (
								options.map((option) => (
									<Pressable
										key={option.value}
										accessibilityRole="button"
										accessibilityState={{ selected: option.value === value }}
										onPress={() => {
											onChange(option.value);
											setOpen(false);
										}}
										style={[styles.option, option.value === value && styles.selectedOption]}>
										<Text style={[styles.optionText, option.value === value && styles.selectedOptionText]}>
											{option.label}
										</Text>
									</Pressable>
								))
							) : (
								<Text style={styles.emptyText}>No options are available yet.</Text>
							)}
						</ScrollView>
					</View>
				</View>
			</Modal>
		</View>
	);
}

const styles = StyleSheet.create({
	card: {
		padding: 16,
		marginBottom: 16,
		borderWidth: 1,
		borderColor: dashboardColors.border,
		borderRadius: 10,
		backgroundColor: dashboardColors.white,
	},
	cardTitle: {
		marginBottom: 5,
		color: dashboardColors.ink,
		fontSize: 16,
		fontWeight: '800',
	},
	cardDetail: {
		marginBottom: 14,
		color: dashboardColors.muted,
		fontSize: 12,
		lineHeight: 18,
	},
	field: {
		gap: 7,
		marginBottom: 12,
	},
	label: {
		color: dashboardColors.ink,
		fontSize: 12,
		fontWeight: '700',
	},
	selectButton: {
		minHeight: 48,
		paddingHorizontal: 12,
		paddingVertical: 10,
		borderWidth: 1,
		borderColor: dashboardColors.border,
		borderRadius: 8,
		flexDirection: 'row',
		alignItems: 'center',
		gap: 10,
		backgroundColor: '#ffffff',
	},
	selectedText: {
		flex: 1,
		color: dashboardColors.ink,
		fontSize: 13,
		lineHeight: 18,
	},
	placeholder: {
		flex: 1,
		color: dashboardColors.muted,
		fontSize: 13,
	},
	chevron: {
		color: dashboardColors.red,
		fontSize: 20,
		fontWeight: '700',
	},
	pressed: {
		opacity: 0.8,
	},
	list: {
		borderTopWidth: 1,
		borderTopColor: dashboardColors.border,
	},
	listRow: {
		paddingVertical: 12,
		borderBottomWidth: 1,
		borderBottomColor: dashboardColors.border,
	},
	listTitle: {
		color: dashboardColors.ink,
		fontSize: 14,
		lineHeight: 19,
		fontWeight: '700',
	},
	listDetail: {
		marginTop: 4,
		color: dashboardColors.muted,
		fontSize: 12,
		lineHeight: 18,
	},
	note: {
		padding: 12,
		borderWidth: 1,
		borderColor: '#e6dcc9',
		borderRadius: 8,
		backgroundColor: '#fbf8f1',
		color: dashboardColors.muted,
		fontSize: 12,
		lineHeight: 18,
	},
	modalBackdrop: {
		flex: 1,
		justifyContent: 'flex-end',
		padding: 12,
		backgroundColor: 'rgba(32, 25, 22, 0.45)',
	},
	modalCard: {
		maxHeight: '80%',
		padding: 16,
		borderRadius: 14,
		backgroundColor: dashboardColors.white,
	},
	modalHeader: {
		flexDirection: 'row',
		alignItems: 'center',
		justifyContent: 'space-between',
		paddingBottom: 12,
		borderBottomWidth: 1,
		borderBottomColor: dashboardColors.border,
	},
	modalTitle: {
		flex: 1,
		marginRight: 12,
		color: dashboardColors.ink,
		fontSize: 17,
		fontWeight: '800',
	},
	closeText: {
		color: dashboardColors.red,
		fontSize: 14,
		fontWeight: '700',
	},
	options: {
		marginTop: 8,
	},
	option: {
		minHeight: 48,
		justifyContent: 'center',
		paddingHorizontal: 10,
		borderBottomWidth: 1,
		borderBottomColor: dashboardColors.border,
	},
	selectedOption: {
		backgroundColor: '#fbf3e2',
	},
	optionText: {
		color: dashboardColors.ink,
		fontSize: 14,
		lineHeight: 20,
	},
	selectedOptionText: {
		color: dashboardColors.deepRed,
		fontWeight: '700',
	},
	emptyText: {
		paddingVertical: 18,
		color: dashboardColors.muted,
		fontSize: 13,
		lineHeight: 19,
	},
});

export const academicStyles = styles;
