import { createContext, useContext, useRef, useState, type ComponentRef, type ReactNode } from 'react';
import {
	ActivityIndicator,
	Pressable,
	RefreshControl,
	ScrollView,
	StyleSheet,
	Text,
	type LayoutChangeEvent,
	View,
} from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { SymbolView, type SymbolViewProps } from 'expo-symbols';

export const dashboardColors = {
	background: '#fbf8f1',
	ink: '#382729',
	muted: '#796e68',
	red: '#a3232a',
	deepRed: '#63272a',
	gold: '#d8b54c',
	border: '#e6dcc9',
	white: '#ffffff',
};

type DashboardNavigationItem = {
	key: string;
	label: string;
	icon: SymbolViewProps['name'];
};

type DashboardNavigationContextValue = {
	registerSection: (key: string, y: number) => void;
};

const DashboardNavigationContext = createContext<DashboardNavigationContextValue | null>(null);

const navigationByRole: Record<string, DashboardNavigationItem[]> = {
	'student workspace': [
		{ key: 'overview', label: 'Home', icon: { ios: 'house.fill', android: 'home', web: 'home' } },
		{ key: 'placements', label: 'Placements', icon: { ios: 'briefcase.fill', android: 'work', web: 'work' } },
		{ key: 'logbook', label: 'Logbook', icon: { ios: 'book.closed.fill', android: 'menu_book', web: 'menu_book' } },
		{ key: 'progress', label: 'Progress', icon: { ios: 'chart.bar.fill', android: 'bar_chart', web: 'bar_chart' } },
	],
	'workplace supervisor': [
		{ key: 'overview', label: 'Home', icon: { ios: 'house.fill', android: 'home', web: 'home' } },
		{ key: 'openings', label: 'Openings', icon: { ios: 'briefcase.fill', android: 'work', web: 'work' } },
		{ key: 'interns', label: 'Interns', icon: { ios: 'person.2.fill', android: 'groups', web: 'groups' } },
		{ key: 'reviews', label: 'Reviews', icon: { ios: 'checkmark.seal.fill', android: 'fact_check', web: 'fact_check' } },
	],
	'academic assessor': [
		{ key: 'students', label: 'Students', icon: { ios: 'person.2.fill', android: 'groups', web: 'groups' } },
		{ key: 'visits', label: 'Visits', icon: { ios: 'calendar', android: 'calendar_month', web: 'calendar_month' } },
		{ key: 'logbooks', label: 'Logbooks', icon: { ios: 'book.closed.fill', android: 'menu_book', web: 'menu_book' } },
		{ key: 'assessment', label: 'Assessment', icon: { ios: 'checkmark.seal.fill', android: 'fact_check', web: 'fact_check' } },
	],
	'department coordinator': [
		{ key: 'overview', label: 'Home', icon: { ios: 'house.fill', android: 'home', web: 'home' } },
		{ key: 'assessors', label: 'Assessors', icon: { ios: 'person.2.fill', android: 'groups', web: 'groups' } },
		{ key: 'placements', label: 'Placements', icon: { ios: 'briefcase.fill', android: 'work', web: 'work' } },
		{ key: 'students', label: 'Students', icon: { ios: 'person.fill', android: 'person', web: 'person' } },
	],
	'institution administrator': [
		{ key: 'overview', label: 'Home', icon: { ios: 'house.fill', android: 'home', web: 'home' } },
		{ key: 'hosts', label: 'Hosts', icon: { ios: 'building.2.fill', android: 'domain', web: 'domain' } },
		{ key: 'departments', label: 'Departments', icon: { ios: 'building.columns.fill', android: 'account_balance', web: 'account_balance' } },
		{ key: 'reports', label: 'Reports', icon: { ios: 'chart.bar.fill', android: 'bar_chart', web: 'bar_chart' } },
	],
};

export function DashboardFrame({
	roleLabel,
	name,
	subtitle,
	refreshing,
	onRefresh,
	onSignOut,
	children,
}: {
	roleLabel: string;
	name: string;
	subtitle: string;
	refreshing: boolean;
	onRefresh: () => void;
	onSignOut: () => void;
	children: ReactNode;
}) {
	const scrollView = useRef<ComponentRef<typeof ScrollView>>(null);
	const sectionPositions = useRef<Record<string, number>>({});
	const [activeNavigation, setActiveNavigation] = useState(roleLabel.toLowerCase() === 'academic assessor' ? 'students' : 'overview');
	const [pendingNavigation, setPendingNavigation] = useState('');
	const navigationItems = navigationByRole[roleLabel.toLowerCase()] ?? [];
	const hour = new Date().getHours();
	const timeGreeting = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';

	function registerSection(key: string, y: number) {
		sectionPositions.current[key] = y;
		if (pendingNavigation === key) {
			scrollView.current?.scrollTo({ y: Math.max(0, y - 10), animated: true });
			setPendingNavigation('');
		}
	}

	function navigateToSection(key: string) {
		setActiveNavigation(key);
		if (key === 'overview') {
			scrollView.current?.scrollTo({ y: 0, animated: true });
			return;
		}
		const position = sectionPositions.current[key];
		if (position === undefined) {
			setPendingNavigation(key);
			return;
		}
		scrollView.current?.scrollTo({ y: Math.max(0, position - 10), animated: true });
	}

	return (
		<SafeAreaView style={styles.safeArea} edges={['top', 'bottom']}>
			<ScrollView
				ref={scrollView}
				style={styles.scrollView}
				contentContainerStyle={styles.content}
				refreshControl={
					<RefreshControl
						refreshing={refreshing}
						onRefresh={onRefresh}
						tintColor={dashboardColors.red}
						colors={[dashboardColors.red, dashboardColors.gold]}
					/>
				}>
				<View style={styles.topBar}>
					<View style={styles.brandMark}>
						<Text style={styles.brandMarkText}>F</Text>
					</View>
					<Text style={styles.brandName}>FIELDNOTE</Text>
					<Pressable
						accessibilityRole="button"
						onPress={onSignOut}
						style={({ pressed }) => [styles.signOut, pressed && styles.pressed]}>
						<Text style={styles.signOutText}>Sign out</Text>
					</Pressable>
				</View>

				<View style={styles.heading}>
					<View style={styles.roleTag}>
						<Text style={styles.roleTagText}>{roleLabel.toUpperCase()}</Text>
					</View>
					<Text style={styles.greeting}>{timeGreeting}, {name || 'there'}.</Text>
					<Text style={styles.subtitle}>{subtitle}</Text>
				</View>
				<DashboardNavigationContext.Provider value={{ registerSection }}>
					{children}
				</DashboardNavigationContext.Provider>
				<Text style={styles.footer}>FIELDNOTE  /  BUILD SKILLS, SHOW YOUR PROGRESS</Text>
			</ScrollView>
			{navigationItems.length ? (
				<View accessibilityRole="tablist" style={styles.bottomNavigation}>
					{navigationItems.map((item) => {
						const selected = activeNavigation === item.key;
						return (
							<Pressable
								key={item.key}
								accessibilityRole="tab"
								accessibilityState={{ selected }}
								accessibilityLabel={item.label}
								onPress={() => navigateToSection(item.key)}
								style={({ pressed }) => [styles.navigationItem, pressed && styles.pressed]}>
								<SymbolView
									name={item.icon}
									tintColor={selected ? dashboardColors.red : dashboardColors.muted}
									size={19}
								/>
								<Text style={[styles.navigationLabel, selected && styles.navigationLabelSelected]}>
									{item.label}
								</Text>
							</Pressable>
						);
					})}
				</View>
			) : null}
		</SafeAreaView>
	);
}

export function MetricTile({ label, value, detail }: { label: string; value: number; detail: string }) {
	return (
		<View style={styles.metricTile}>
			<Text style={styles.metricValue}>{value}</Text>
			<Text style={styles.metricLabel}>{label}</Text>
			<Text style={styles.metricDetail}>{detail}</Text>
		</View>
	);
}

export function SectionHeading({ title, detail, navKey }: { title: string; detail?: string; navKey?: string }) {
	const navigation = useContext(DashboardNavigationContext);
	const handleLayout = (event: LayoutChangeEvent) => {
		if (navKey) navigation?.registerSection(navKey, event.nativeEvent.layout.y);
	};
	return (
		<View onLayout={handleLayout} style={styles.sectionHeading}>
			<Text style={styles.sectionTitle}>{title}</Text>
			{detail ? <Text style={styles.sectionDetail}>{detail}</Text> : null}
		</View>
	);
}

export function StatusBadge({ status }: { status: string }) {
	const normalized = status.toLowerCase();
	const statusStyle = normalized === 'accepted' || normalized === 'approved'
		? styles.statusPositive
		: normalized === 'rejected'
			? styles.statusMuted
			: styles.statusPending;
	return (
		<View style={[styles.statusBadge, statusStyle]}>
			<Text style={styles.statusText}>{status.replaceAll('_', ' ')}</Text>
		</View>
	);
}

export function EmptyState({ message }: { message: string }) {
	return (
		<View style={styles.emptyState}>
			<Text style={styles.emptyText}>{message}</Text>
		</View>
	);
}

export function DashboardLoadState({
	loading,
	error,
	onRetry,
}: {
	loading: boolean;
	error: string;
	onRetry: () => void;
}) {
	if (loading) {
		return (
			<View style={styles.loadState}>
				<ActivityIndicator color={dashboardColors.red} />
				<Text style={styles.loadText}>Loading your dashboard</Text>
			</View>
		);
	}
	if (!error) return null;
	return (
		<View style={styles.errorState}>
			<Text style={styles.errorText}>{error}</Text>
			<Pressable onPress={onRetry} style={styles.retryButton}>
				<Text style={styles.retryText}>Try again</Text>
			</Pressable>
		</View>
	);
}

export const dashboardStyles = StyleSheet.create({
	metrics: {
		flexDirection: 'row',
		flexWrap: 'wrap',
		gap: 10,
	},
	list: {
		borderTopWidth: 1,
		borderTopColor: dashboardColors.border,
	},
	row: {
		paddingVertical: 14,
		borderBottomWidth: 1,
		borderBottomColor: dashboardColors.border,
	},
	rowTop: {
		flexDirection: 'row',
		alignItems: 'flex-start',
		justifyContent: 'space-between',
		gap: 10,
	},
	rowTitle: {
		flex: 1,
		color: dashboardColors.ink,
		fontSize: 14,
		lineHeight: 19,
		fontWeight: '700',
	},
	rowMeta: {
		marginTop: 5,
		color: dashboardColors.muted,
		fontSize: 12,
		lineHeight: 18,
	},
	rowFoot: {
		marginTop: 8,
		color: '#8d8174',
		fontSize: 10,
	},
	profileLine: {
		marginTop: 15,
		paddingTop: 13,
		borderTopWidth: 1,
		borderTopColor: '#946c54',
		color: '#f8e9c7',
		fontSize: 12,
		lineHeight: 18,
	},
});

const styles = StyleSheet.create({
	safeArea: {
		flex: 1,
		backgroundColor: dashboardColors.background,
	},
	scrollView: {
		flex: 1,
	},
	content: {
		width: '100%',
		maxWidth: 760,
		alignSelf: 'center',
		paddingHorizontal: 22,
		paddingBottom: 20,
	},
	bottomNavigation: {
		minHeight: 62,
		paddingHorizontal: 8,
		paddingTop: 7,
		borderTopWidth: StyleSheet.hairlineWidth,
		borderTopColor: dashboardColors.border,
		backgroundColor: dashboardColors.white,
		flexDirection: 'row',
		justifyContent: 'space-around',
		alignItems: 'center',
	},
	navigationItem: {
		flex: 1,
		minHeight: 48,
		alignItems: 'center',
		justifyContent: 'center',
		gap: 3,
	},
	navigationLabel: {
		color: dashboardColors.muted,
		fontSize: 10,
		fontWeight: '600',
	},
	navigationLabelSelected: {
		color: dashboardColors.red,
		fontWeight: '800',
	},
	topBar: {
		minHeight: 64,
		flexDirection: 'row',
		alignItems: 'center',
		gap: 9,
		borderBottomWidth: 1,
		borderBottomColor: dashboardColors.border,
	},
	brandMark: {
		width: 31,
		height: 31,
		borderRadius: 9,
		borderBottomWidth: 2,
		borderBottomColor: dashboardColors.gold,
		alignItems: 'center',
		justifyContent: 'center',
		backgroundColor: dashboardColors.red,
	},
	brandMarkText: {
		color: dashboardColors.white,
		fontSize: 16,
		fontWeight: '800',
	},
	brandName: {
		color: dashboardColors.ink,
		fontSize: 11,
		fontWeight: '800',
		letterSpacing: 1.1,
	},
	signOut: {
		minHeight: 38,
		paddingHorizontal: 12,
		marginLeft: 'auto',
		borderWidth: 1,
		borderColor: '#d6b34e',
		borderRadius: 7,
		alignItems: 'center',
		justifyContent: 'center',
	},
	signOutText: {
		color: dashboardColors.deepRed,
		fontSize: 12,
		fontWeight: '700',
	},
	heading: {
		paddingTop: 25,
		paddingBottom: 20,
	},
	roleTag: {
		alignSelf: 'flex-start',
		paddingHorizontal: 8,
		paddingVertical: 5,
		borderRadius: 4,
		backgroundColor: '#f1e4bf',
	},
	roleTagText: {
		color: dashboardColors.deepRed,
		fontSize: 9,
		fontWeight: '800',
		letterSpacing: 0.9,
	},
	greeting: {
		marginTop: 12,
		color: dashboardColors.ink,
		fontSize: 27,
		lineHeight: 33,
		fontWeight: '800',
	},
	subtitle: {
		marginTop: 6,
		color: dashboardColors.muted,
		fontSize: 13,
		lineHeight: 19,
	},
	metricTile: {
		flexGrow: 1,
		flexBasis: '46%',
		minWidth: 135,
		minHeight: 102,
		padding: 13,
		borderWidth: 1,
		borderColor: dashboardColors.border,
		borderTopWidth: 3,
		borderTopColor: dashboardColors.gold,
		borderRadius: 7,
		backgroundColor: dashboardColors.white,
	},
	metricValue: {
		color: dashboardColors.red,
		fontSize: 25,
		lineHeight: 29,
		fontWeight: '800',
	},
	metricLabel: {
		marginTop: 5,
		color: dashboardColors.ink,
		fontSize: 12,
		fontWeight: '700',
	},
	metricDetail: {
		marginTop: 3,
		color: dashboardColors.muted,
		fontSize: 10,
	},
	sectionHeading: {
		marginTop: 27,
		marginBottom: 7,
	},
	sectionTitle: {
		color: dashboardColors.ink,
		fontSize: 16,
		lineHeight: 22,
		fontWeight: '800',
	},
	sectionDetail: {
		marginTop: 3,
		color: dashboardColors.muted,
		fontSize: 11,
	},
	statusBadge: {
		paddingHorizontal: 8,
		paddingVertical: 4,
		borderRadius: 4,
		flexShrink: 0,
	},
	statusPositive: {
		backgroundColor: '#f3e4df',
	},
	statusPending: {
		backgroundColor: '#f7efda',
	},
	statusMuted: {
		backgroundColor: '#eee9e2',
	},
	statusText: {
		color: dashboardColors.deepRed,
		fontSize: 9,
		fontWeight: '800',
		textTransform: 'capitalize',
	},
	emptyState: {
		paddingVertical: 17,
	},
	emptyText: {
		color: dashboardColors.muted,
		fontSize: 12,
		lineHeight: 18,
	},
	loadState: {
		minHeight: 150,
		alignItems: 'center',
		justifyContent: 'center',
		gap: 10,
	},
	loadText: {
		color: dashboardColors.muted,
		fontSize: 12,
	},
	errorState: {
		padding: 15,
		borderWidth: 1,
		borderColor: '#e7c3bd',
		borderRadius: 7,
		backgroundColor: '#fff0ed',
	},
	errorText: {
		color: dashboardColors.deepRed,
		fontSize: 12,
		lineHeight: 18,
	},
	retryButton: {
		alignSelf: 'flex-start',
		paddingVertical: 8,
	},
	retryText: {
		color: dashboardColors.red,
		fontSize: 12,
		fontWeight: '700',
	},
	footer: {
		marginTop: 34,
		paddingTop: 14,
		borderTopWidth: 1,
		borderTopColor: dashboardColors.border,
		color: dashboardColors.muted,
		fontSize: 9,
		fontWeight: '700',
		letterSpacing: 0.6,
	},
	pressed: {
		opacity: 0.75,
	},
});