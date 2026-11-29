import { SymbolView } from 'expo-symbols';
import { useRouter } from 'expo-router';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

const features = [
	{
		icon: { ios: 'briefcase', android: 'work', web: 'work' },
		title: 'Find your placement',
		description: 'Explore opportunities and keep your applications in one place.',
		color: '#f4e4e1',
		iconColor: '#a3232a',
	},
	{
		icon: { ios: 'book.closed', android: 'menu_book', web: 'menu_book' },
		title: 'Keep a clear record',
		description: 'Capture weekly progress in your internship logbook.',
		color: '#f8eee2',
		iconColor: '#9a5725',
	},
	{
		icon: { ios: 'person.2', android: 'groups', web: 'groups' },
		title: 'Stay in sync',
		description: 'Bring students, workplace supervisors, assessors, and coordinators together.',
		color: '#f5ecd3',
		iconColor: '#8d571f',
	},
] as const;

export default function WelcomeScreen() {
	const router = useRouter();

	return (
		<SafeAreaView style={styles.safeArea} edges={['top']}>
			<ScrollView contentContainerStyle={styles.content}>
				<View style={styles.header}>
					<View style={styles.brandMark}>
						<SymbolView
							name={{ ios: 'arrow.up.right', android: 'trending_up', web: 'trending_up' }}
							tintColor="#ffffff"
							size={18}
						/>
					</View>
					<Text style={styles.brandName}>FIELDNOTE</Text>
					<Text style={styles.headerLabel}>INTERNSHIP MANAGEMENT</Text>
				</View>

				<View style={styles.hero}>
					<Text style={styles.eyebrow}>YOUR NEXT CHAPTER STARTS HERE</Text>
					<Text style={styles.title}>Make every{ '\n' }experience count.</Text>
					<Text style={styles.intro}>
						One place to discover internships, document your work, and stay connected with your
						academic and workplace teams.
					</Text>
					<Pressable
						accessibilityRole="button"
						onPress={() => router.push('/explore')}
						style={({ pressed }) => [styles.primaryButton, pressed && styles.pressed]}>
						<Text style={styles.primaryButtonText}>Explore the portal</Text>
						<SymbolView
							name={{ ios: 'arrow.right', android: 'arrow_forward', web: 'arrow_forward' }}
							tintColor="#ffffff"
							size={17}
						/>
					</Pressable>
					<View style={styles.authActions}>
						<Pressable
							accessibilityRole="button"
							onPress={() => router.push('/login')}
							style={({ pressed }) => [styles.secondaryButton, pressed && styles.pressed]}>
							<Text style={styles.secondaryButtonText}>Sign in</Text>
						</Pressable>
						<Pressable
							accessibilityRole="button"
							onPress={() => router.push('/register')}
							style={({ pressed }) => [styles.registerButton, pressed && styles.pressed]}>
							<Text style={styles.registerButtonText}>Create account</Text>
						</Pressable>
					</View>
					<Text style={styles.audience}>For students · workplace supervisors · assessors · coordinators</Text>
				</View>

				<View style={styles.progressPanel}>
					<View style={styles.progressTopline}>
						<Text style={styles.panelKicker}>A BETTER WAY TO GROW</Text>
						<View style={styles.liveIndicator}>
							<View style={styles.liveDot} />
							<Text style={styles.liveText}>ALL IN ONE PLACE</Text>
						</View>
					</View>
					<Text style={styles.panelTitle}>From first application to final evaluation.</Text>
					<View style={styles.journey}>
						<View style={styles.journeyStep}>
							<Text style={styles.stepNumber}>01</Text>
							<Text style={styles.stepLabel}>Discover</Text>
						</View>
						<View style={styles.journeyLine} />
						<View style={styles.journeyStep}>
							<Text style={styles.stepNumber}>02</Text>
							<Text style={styles.stepLabel}>Document</Text>
						</View>
						<View style={styles.journeyLine} />
						<View style={styles.journeyStep}>
							<Text style={styles.stepNumber}>03</Text>
							<Text style={styles.stepLabel}>Evaluate</Text>
						</View>
					</View>
				</View>

				<View style={styles.sectionHeading}>
					<Text style={styles.sectionEyebrow}>ONE CONNECTED WORKFLOW</Text>
					<Text style={styles.sectionTitle}>Everything internships need.</Text>
				</View>

				<View style={styles.featureList}>
					{features.map((feature, index) => (
						<View key={feature.title} style={[styles.feature, index > 0 && styles.featureDivider]}>
							<View style={[styles.featureIcon, { backgroundColor: feature.color }]}>
								<SymbolView name={feature.icon} tintColor={feature.iconColor} size={21} />
							</View>
							<View style={styles.featureCopy}>
								<Text style={styles.featureTitle}>{feature.title}</Text>
								<Text style={styles.featureDescription}>{feature.description}</Text>
							</View>
							<SymbolView
								name={{ ios: 'arrow.up.right', android: 'north_east', web: 'north_east' }}
								tintColor="#728078"
								size={15}
							/>
						</View>
					))}
				</View>

				<View style={styles.footer}>
					<Text style={styles.footerBrand}>FIELDNOTE</Text>
					<Text style={styles.footerText}>Build skills. Show your progress. Move forward.</Text>
				</View>
			</ScrollView>
		</SafeAreaView>
	);
}

const styles = StyleSheet.create({
	safeArea: {
		flex: 1,
		backgroundColor: '#fbf8f1',
	},
	content: {
		width: '100%',
		maxWidth: 760,
		alignSelf: 'center',
		paddingHorizontal: 24,
		paddingBottom: 46,
	},
	header: {
		minHeight: 68,
		flexDirection: 'row',
		alignItems: 'center',
		borderBottomWidth: 1,
		borderBottomColor: '#eadfc8',
		gap: 10,
	},
	brandMark: {
		width: 34,
		height: 34,
		borderRadius: 10,
		alignItems: 'center',
		justifyContent: 'center',
		backgroundColor: '#a3232a',
	},
	brandName: {
		color: '#382729',
		fontSize: 13,
		fontWeight: '800',
		letterSpacing: 1.3,
	},
	headerLabel: {
		marginLeft: 'auto',
		color: '#82766a',
		fontSize: 9,
		fontWeight: '700',
		letterSpacing: 1,
	},
	hero: {
		paddingTop: 48,
		paddingBottom: 36,
		alignItems: 'flex-start',
	},
	eyebrow: {
		color: '#a3232a',
		fontSize: 10,
		fontWeight: '800',
		letterSpacing: 1.2,
		marginBottom: 14,
	},
	title: {
		maxWidth: 590,
		color: '#382729',
		fontSize: 43,
		lineHeight: 48,
		fontWeight: '800',
	},
	intro: {
		maxWidth: 510,
		marginTop: 16,
		color: '#58665d',
		fontSize: 15,
		lineHeight: 23,
	},
	primaryButton: {
		minHeight: 50,
		paddingHorizontal: 18,
		marginTop: 23,
		borderRadius: 7,
		flexDirection: 'row',
		alignItems: 'center',
		justifyContent: 'center',
		gap: 12,
		backgroundColor: '#a3232a',
	},
	primaryButtonText: {
		color: '#ffffff',
		fontSize: 14,
		fontWeight: '700',
	},
	pressed: {
		opacity: 0.82,
	},
	authActions: {
		flexDirection: 'row',
		flexWrap: 'wrap',
		gap: 10,
		marginTop: 11,
	},
	secondaryButton: {
		minHeight: 43,
		minWidth: 112,
		paddingHorizontal: 15,
		borderWidth: 1,
		borderColor: '#d6b34e',
		borderRadius: 7,
		alignItems: 'center',
		justifyContent: 'center',
	},
	secondaryButtonText: {
		color: '#8d2027',
		fontSize: 13,
		fontWeight: '700',
	},
	registerButton: {
		minHeight: 43,
		paddingHorizontal: 8,
		alignItems: 'center',
		justifyContent: 'center',
	},
	registerButtonText: {
		color: '#8d2027',
		fontSize: 13,
		fontWeight: '700',
	},
	audience: {
		marginTop: 14,
		color: '#78857c',
		fontSize: 11,
		lineHeight: 17,
	},
	progressPanel: {
		padding: 20,
		borderRadius: 8,
		backgroundColor: '#63272a',
	},
	progressTopline: {
		flexDirection: 'row',
		alignItems: 'center',
		justifyContent: 'space-between',
		gap: 12,
	},
	panelKicker: {
		color: '#ead588',
		fontSize: 9,
		fontWeight: '800',
		letterSpacing: 1.1,
	},
	liveIndicator: {
		flexDirection: 'row',
		alignItems: 'center',
		gap: 6,
	},
	liveDot: {
		width: 6,
		height: 6,
		borderRadius: 3,
		backgroundColor: '#e3bf4f',
	},
	liveText: {
		color: '#d5dfd6',
		fontSize: 8,
		fontWeight: '700',
		letterSpacing: 0.7,
	},
	panelTitle: {
		marginTop: 16,
		color: '#ffffff',
		fontSize: 19,
		lineHeight: 25,
		fontWeight: '700',
	},
	journey: {
		flexDirection: 'row',
		alignItems: 'center',
		marginTop: 22,
	},
	journeyStep: {
		minWidth: 60,
	},
	stepNumber: {
		color: '#e3bf4f',
		fontSize: 10,
		fontWeight: '800',
	},
	stepLabel: {
		marginTop: 5,
		color: '#eef3ee',
		fontSize: 11,
		fontWeight: '600',
	},
	journeyLine: {
		height: 1,
		flex: 1,
		marginHorizontal: 9,
		marginBottom: 13,
		backgroundColor: '#9b6966',
	},
	sectionHeading: {
		marginTop: 37,
		marginBottom: 10,
	},
	sectionEyebrow: {
		color: '#738278',
		fontSize: 9,
		fontWeight: '800',
		letterSpacing: 1.1,
	},
	sectionTitle: {
		marginTop: 7,
		color: '#382729',
		fontSize: 22,
		lineHeight: 28,
		fontWeight: '700',
	},
	featureList: {
		marginTop: 5,
	},
	feature: {
		minHeight: 86,
		flexDirection: 'row',
		alignItems: 'center',
		gap: 13,
	},
	featureDivider: {
		borderTopWidth: 1,
		borderTopColor: '#eadfc8',
	},
	featureIcon: {
		width: 43,
		height: 43,
		flexShrink: 0,
		borderRadius: 12,
		alignItems: 'center',
		justifyContent: 'center',
	},
	featureCopy: {
		flex: 1,
	},
	featureTitle: {
		color: '#26382c',
		fontSize: 14,
		fontWeight: '700',
	},
	featureDescription: {
		marginTop: 4,
		color: '#68756c',
		fontSize: 12,
		lineHeight: 17,
	},
	footer: {
		paddingTop: 21,
		marginTop: 22,
		borderTopWidth: 1,
		borderTopColor: '#e4e8e2',
	},
	footerBrand: {
		color: '#a3232a',
		fontSize: 9,
		fontWeight: '800',
		letterSpacing: 1.2,
	},
	footerText: {
		marginTop: 7,
		color: '#78857c',
		fontSize: 11,
		lineHeight: 16,
	},
});
