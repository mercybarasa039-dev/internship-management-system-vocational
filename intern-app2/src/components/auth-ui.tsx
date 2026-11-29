import type { ReactNode } from 'react';
import {
	ActivityIndicator,
	Pressable,
	ScrollView,
	StyleSheet,
	Text,
	TextInput,
	TextInputProps,
	View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

const colors = {
	background: '#fbf8f1',
	ink: '#382729',
	muted: '#796e68',
	red: '#a3232a',
	deepRed: '#63272a',
	gold: '#d8b54c',
	border: '#e6dcc9',	
};

export function AuthShell({
	title,
	subtitle,
	children,
}: {
	title: string;
	subtitle: string;
	children: ReactNode;
}) {
	return (
		<SafeAreaView style={styles.safeArea}>
			<ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
				<View style={styles.brandRow}>
					<View style={styles.brandMark}>
						<Text style={styles.brandMarkText}>F</Text>
					</View>
					<Text style={styles.brandName}>FIELDNOTE</Text>
					<Text style={styles.brandCaption}>INTERNSHIP PORTAL</Text>
				</View>
				<View style={styles.heading}>
					<Text style={styles.eyebrow}>YOUR INTERNSHIP, IN GOOD HANDS</Text>
					<Text style={styles.title}>{title}</Text>
					<Text style={styles.subtitle}>{subtitle}</Text>
				</View>
				<View style={styles.form}>{children}</View>
				<View style={styles.footer}>
					<View style={styles.footerRule} />
					<Text style={styles.footerText}>Build skills. Show your progress. Move forward.</Text>
				</View>
			</ScrollView>
		</SafeAreaView>
	);
}

export function AuthField({ label, ...inputProps }: { label: string } & TextInputProps) {
	return (
		<View style={styles.field}>
			<Text style={styles.label}>{label}</Text>
			<TextInput
				placeholderTextColor="#9a8e82"
				selectionColor={colors.red}
				style={styles.input}
				{...inputProps}
			/>
		</View>
	);
}

export function AuthButton({
	label,
	loading,
	onPress,
}: {
	label: string;
	loading: boolean;
	onPress: () => void;
}) {
	return (
		<Pressable
			accessibilityRole="button"
			accessibilityState={{ disabled: loading }}
			disabled={loading}
			onPress={onPress}
			style={({ pressed }) => [styles.submit, pressed && !loading && styles.pressed]}>
			{loading ? <ActivityIndicator color="#ffffff" /> : <Text style={styles.submitText}>{label}</Text>}
		</Pressable>
	);
}

export function AuthMessage({
	message,
	kind = 'error',
}: {
	message: string;
	kind?: 'error' | 'success';
}) {
	if (!message) return null;
	return (
		<View style={[styles.message, kind === 'success' ? styles.successMessage : styles.errorMessage]}>
			<Text style={kind === 'success' ? styles.successText : styles.errorText}>{message}</Text>
		</View>
	);
}

export const authStyles = StyleSheet.create({
	linkRow: {
		flexDirection: 'row',
		flexWrap: 'wrap',
		justifyContent: 'center',
		alignItems: 'center',
		gap: 5,
		marginTop: 18,
	},
	linkPrompt: {
		color: colors.muted,
		fontSize: 13,
	},
	link: {
		color: colors.red,
		fontSize: 13,
		fontWeight: '700',
	},
	forgotLink: {
		alignSelf: 'flex-end',
		paddingVertical: 4,
		marginTop: -4,
	},
	roleGroup: {
		flexDirection: 'row',
		gap: 10,
	},
	roleOption: {
		flex: 1,
		minHeight: 46,
		borderWidth: 1,
		borderColor: colors.border,
		borderRadius: 7,
		alignItems: 'center',
		justifyContent: 'center',
		backgroundColor: '#ffffff',
	},
	roleOptionSelected: {
		borderColor: colors.red,
		backgroundColor: '#f8ebdf',
	},
	roleText: {
		color: colors.muted,
		fontSize: 13,
		fontWeight: '600',
	},
	roleTextSelected: {
		color: colors.deepRed,
		fontWeight: '800',
	},
	sectionLabel: {
		marginBottom: 9,
		color: colors.ink,
		fontSize: 13,
		fontWeight: '700',
	},
	formNote: {
		color: colors.muted,
		fontSize: 12,
		lineHeight: 18,
	},
});

const styles = StyleSheet.create({
	safeArea: {
		flex: 1,
		backgroundColor: colors.background,
	},
	content: {
		width: '100%',
		maxWidth: 520,
		alignSelf: 'center',
		paddingHorizontal: 24,
		paddingBottom: 32,
	},
	brandRow: {
		minHeight: 68,
		flexDirection: 'row',
		alignItems: 'center',
		gap: 9,
		borderBottomWidth: 1,
		borderBottomColor: colors.border,
	},
	brandMark: {
		width: 32,
		height: 32,
		borderRadius: 9,
		alignItems: 'center',
		justifyContent: 'center',
		backgroundColor: colors.red,
		borderBottomWidth: 2,
		borderBottomColor: colors.gold,
	},
	brandMarkText: {
		color: '#ffffff',
		fontSize: 17,
		fontWeight: '800',
	},
	brandName: {
		color: colors.ink,
		fontSize: 12,
		fontWeight: '800',
		letterSpacing: 1.2,
	},
	brandCaption: {
		marginLeft: 'auto',
		color: colors.muted,
		fontSize: 9,
		fontWeight: '700',
		letterSpacing: 0.8,
	},
	heading: {
		paddingTop: 38,
		paddingBottom: 23,
	},
	eyebrow: {
		marginBottom: 10,
		color: colors.red,
		fontSize: 9,
		fontWeight: '800',
		letterSpacing: 1,
	},
	title: {
		color: colors.ink,
		fontSize: 32,
		lineHeight: 38,
		fontWeight: '800',
	},
	subtitle: {
		marginTop: 9,
		color: colors.muted,
		fontSize: 14,
		lineHeight: 21,
	},
	form: {
		gap: 15,
	},
	field: {
		gap: 7,
	},
	label: {
		color: colors.ink,
		fontSize: 12,
		fontWeight: '700',
	},
	input: {
		minHeight: 48,
		paddingHorizontal: 13,
		borderWidth: 1,
		borderColor: colors.border,
		borderRadius: 7,
		backgroundColor: '#ffffff',
		color: colors.ink,
		fontSize: 14,
	},
	submit: {
		minHeight: 49,
		marginTop: 4,
		borderRadius: 7,
		alignItems: 'center',
		justifyContent: 'center',
		backgroundColor: colors.red,
		borderBottomWidth: 3,
		borderBottomColor: colors.gold,
	},
	submitText: {
		color: '#ffffff',
		fontSize: 14,
		fontWeight: '800',
	},
	pressed: {
		opacity: 0.82,
	},
	message: {
		paddingHorizontal: 12,
		paddingVertical: 11,
		borderWidth: 1,
		borderRadius: 7,
	},
	errorMessage: {
		borderColor: '#e8b9b6',
		backgroundColor: '#fff0ed',
	},
	successMessage: {
		borderColor: '#dfc671',
		backgroundColor: '#fff8df',
	},
	errorText: {
		color: '#86272c',
		fontSize: 12,
		lineHeight: 18,
	},
	successText: {
		color: '#664e16',
		fontSize: 12,
		lineHeight: 18,
	},
	footer: {
		marginTop: 35,
	},
	footerRule: {
		height: 2,
		width: 36,
		backgroundColor: colors.gold,
	},
	footerText: {
		marginTop: 11,
		color: colors.muted,
		fontSize: 11,
	},
});