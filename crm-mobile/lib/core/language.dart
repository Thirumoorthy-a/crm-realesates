import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';

class AppLanguage {
  static final locale = ValueNotifier(const Locale('en'));
  static Future<void> restore() async {
    locale.value = Locale(
      (await SharedPreferences.getInstance()).getString('language') ?? 'en',
    );
  }

  static Future<void> change(String language) async {
    locale.value = Locale(language);
    await (await SharedPreferences.getInstance()).setString(
      'language',
      language,
    );
  }

  static String translate(String text) {
    if (locale.value.languageCode != 'ta') return text;
    return tamil[text] ??
        tamil.entries
            .where((e) => e.key.toLowerCase() == text.toLowerCase())
            .map((e) => e.value)
            .firstOrNull ??
        text;
  }

  static const tamil = <String, String>{
    'Signing in...': 'உள்நுழைகிறது...',
    'Send reset link': 'மீட்டமைப்பு இணைப்பை அனுப்பு',
    'Monthly bookings': 'மாத முன்பதிவுகள்',
    'Unassigned leads': 'ஒதுக்கப்படாத விசாரணைகள்',
    'Budget min': 'குறைந்தபட்ச பட்ஜெட்',
    'Budget max': 'அதிகபட்ச பட்ஜெட்',
    'Search name, phone or email': 'பெயர், தொலைபேசி அல்லது மின்னஞ்சல் தேடு',
    'Source / campaign': 'மூலம் / விளம்பரம்',
    'Remarks': 'குறிப்புகள்',
    'Outcome': 'அழைப்பின் முடிவு',
    'Type': 'வகை',
    'Date and time': 'தேதி மற்றும் நேரம்',
    'Choose date and time': 'தேதி மற்றும் நேரத்தைத் தேர்ந்தெடு',
    'Record enquiry': 'விசாரணையைப் பதிவு செய்',
    'Previous': 'முந்தையது',
    'Next': 'அடுத்தது',
    'all': 'அனைத்தும்',
    'Feedback': 'கருத்து',
    'Not reachable': 'தொடர்பு கொள்ள முடியவில்லை',
    'Call back requested': 'மீண்டும் அழைக்கக் கோரினார்',
    'Interested': 'ஆர்வம் உள்ளது',
    'Not interested': 'ஆர்வம் இல்லை',
    'Wrong number': 'தவறான எண்',
    'Already purchased': 'ஏற்கனவே வாங்கியுள்ளார்',
    'Budget mismatch': 'பட்ஜெட் பொருந்தவில்லை',
    'Other': 'மற்றவை',
    'Notifications are off': 'அறிவிப்புகள் அணைக்கப்பட்டுள்ளன',
    'Lost reason (required)': 'இழந்ததற்கான காரணம் (தேவை)',
    'Cancel this task?': 'இந்தப் பணியை ரத்து செய்யவா?',
    'Discard local change?': 'உள்ளூர் மாற்றத்தை நீக்கவா?',
    'Sign out?': 'வெளியேறவா?',
    'Unlock Murugan CRM': 'முருகன் CRM திறக்க',
    'No pending follow-ups.': 'நிலுவை பின்தொடர்வுகள் இல்லை.',
    'No scheduled site visits.': 'திட்டமிட்ட வருகைகள் இல்லை.',
    'Home': 'முகப்பு',
    'Leads': 'வாடிக்கையாளர் விசாரணைகள்',
    'Follow-ups': 'பின்தொடர்வுகள்',
    'Reports': 'அறிக்கைகள்',
    'More': 'மேலும்',
    'Murugan CRM': 'முருகன் CRM',
    'Real Estate Sales Management': 'மனை விற்பனை மேலாண்மை',
    'Sign in': 'உள்நுழைக',
    'Email': 'மின்னஞ்சல்',
    'Password': 'கடவுச்சொல்',
    'Forgot password?': 'கடவுச்சொல்லை மறந்துவிட்டீர்களா?',
    'Save': 'சேமி',
    'Cancel': 'ரத்து',
    'OK': 'சரி',
    'Continue': 'தொடர்க',
    'Name': 'பெயர்',
    'Phone': 'தொலைபேசி',
    'Source': 'மூலம்',
    'Status': 'நிலை',
    'New': 'புதியது',
    'Contacted': 'தொடர்பு கொண்டது',
    'Qualified': 'தகுதியானது',
    'Won': 'வெற்றி',
    'Lost': 'இழந்தது',
    'HOT': 'அதிக ஆர்வம்',
    'WARM': 'மிதமான ஆர்வம்',
    'COLD': 'குறைந்த ஆர்வம்',
    'All leads': 'அனைத்து விசாரணைகள்',
    'Add lead': 'விசாரணை சேர்க்க',
    'Edit lead': 'விசாரணையைத் திருத்து',
    'Lead details': 'விசாரணை விவரங்கள்',
    'Call': 'அழைப்பு',
    'WhatsApp': 'வாட்ஸ்அப்',
    'Record call note': 'அழைப்புக் குறிப்பை பதிவு செய்',
    'Update lead status': 'விசாரணை நிலையை மாற்று',
    'Activity timeline': 'செயல்பாட்டு வரலாறு',
    'Assign lead': 'விசாரணையை ஒதுக்கு',
    'Assign': 'ஒதுக்கு',
    'Executive': 'விற்பனைப் பணியாளர்',
    'Reason': 'காரணம்',
    'Interest level': 'ஆர்வத்தின் அளவு',
    'Project': 'திட்டம்',
    'Projects': 'திட்டங்கள்',
    'Customers': 'வாடிக்கையாளர்கள்',
    'Calendar': 'நாட்காட்டி',
    'Site visits': 'நேரடி வருகைகள்',
    'Notifications': 'அறிவிப்புகள்',
    'Team dashboard': 'குழு விவரங்கள்',
    'My profile': 'எனது சுயவிவரம்',
    'Settings': 'அமைப்புகள்',
    'Appearance': 'தோற்றம்',
    'Light': 'ஒளி',
    'Dark': 'இருள்',
    'Use phone theme': 'தொலைபேசி தோற்றத்தைப் பயன்படுத்து',
    'Sign out': 'வெளியேறு',
    'Language': 'மொழி',
    'English': 'English',
    'Tamil': 'தமிழ்',
    'Save profile': 'சுயவிவரத்தைச் சேமி',
    'Role': 'பங்கு',
    'Profile saved': 'சுயவிவரம் சேமிக்கப்பட்டது',
    'Save changes': 'மாற்றங்களைச் சேமி',
    'View leads': 'விசாரணைகளைக் காண்க',
    'All projects': 'அனைத்து திட்டங்கள்',
    'No project': 'திட்டம் இல்லை',
    'All': 'அனைத்தும்',
    'Apply': 'பயன்படுத்து',
    'Clear filters': 'வடிகட்டிகளை அழி',
    'Filter leads': 'விசாரணைகளை வடிகட்டு',
    'Choose enquiry dates': 'விசாரணை தேதிகளைத் தேர்ந்தெடு',
    'Sales pipeline': 'விற்பனை நிலைகள்',
    'Lead sources': 'விசாரணை மூலங்கள்',
    'All dates': 'அனைத்து தேதிகள்',
    'Clear date filter': 'தேதி வடிகட்டியை அழி',
    'Today only': 'இன்று மட்டும்',
    'upcoming': 'வரவிருப்பவை',
    'overdue': 'காலம் கடந்தவை',
    'completed': 'முடிந்தவை',
    'cancelled': 'ரத்து செய்தவை',
    'Complete': 'முடிக்க',
    'Reschedule': 'மறு திட்டமிடல்',
    'Cancel task': 'பணியை ரத்து செய்',
    'Today\'s leads': 'இன்றைய விசாரணைகள்',
    'Today\'s follow-ups': 'இன்றைய பின்தொடர்வுகள்',
    'Today\'s site visits': 'இன்றைய வருகைகள்',
    'Today\'s sales': 'இன்றைய விற்பனை',
    'Today\'s bookings': 'இன்றைய முன்பதிவுகள்',
    'Pending leads': 'நிலுவை விசாரணைகள்',
    'Hot leads': 'அதிக ஆர்வ விசாரணைகள்',
    'Closed won': 'வெற்றியடைந்தவை',
    'Closed lost': 'இழந்தவை',
    'Recent leads': 'சமீபத்திய விசாரணைகள்',
    'Upcoming tasks': 'வரவிருக்கும் பணிகள்',
    'Completed site visits': 'முடிந்த நேரடி வருகைகள்',
    'Scheduled site visits': 'திட்டமிட்ட வருகைகள்',
    'Monthly booking target': 'மாத முன்பதிவு இலக்கு',
    'Target bookings': 'முன்பதிவு இலக்கு',
    'Notes': 'குறிப்புகள்',
    'Team': 'குழு',
    'Added': 'சேர்க்கப்பட்டது',
    'Budget': 'வரவு செலவுத் திட்டம்',
    'Plot size': 'மனை அளவு',
    'Preferred location': 'விருப்பமான இடம்',
    'Last contacted': 'கடைசியாக தொடர்பு கொண்டது',
    'Next follow-up': 'அடுத்த பின்தொடர்வு',
    'Enquiry history': 'விசாரணை வரலாறு',
    'Repeat customer': 'மீண்டும் விசாரித்த வாடிக்கையாளர்',
    'Try again': 'மீண்டும் முயற்சி',
    'Confirm': 'உறுதி செய்',
    'Keep': 'வைத்திரு',
    'Sync now': 'இப்போது ஒத்திசை',
    'Offline changes': 'இணையமற்ற மாற்றங்கள்',
    'Discard local change': 'உள்ளூர் மாற்றத்தை நீக்கு',
    'Phone notifications': 'தொலைபேசி அறிவிப்புகள்',
    'Test alert sound': 'அறிவிப்பு ஒலியைச் சோதி',
    'Precise reminder timing': 'துல்லியமான நினைவூட்டல் நேரம்',
    'Enable notifications': 'அறிவிப்புகளை இயக்கு',
    'Continue without alerts': 'அறிவிப்புகள் இன்றி தொடர்க',
    'Biometric unlock': 'கைரேகை / முக அடையாள திறப்பு',
    'Online': 'இணையத்தில்',
    'Search': 'தேடு',
    'Lead': 'விசாரணை',
    'No records available.': 'பதிவுகள் இல்லை.',
    'No activity recorded.': 'செயல்பாடு பதிவாகவில்லை.',
    'Complete follow-up': 'பின்தொடர்வை முடி',
    'Complete site visit': 'நேரடி வருகையை முடி',
    'Schedule follow-up': 'பின்தொடர்வைத் திட்டமிடு',
    'Schedule site visit': 'நேரடி வருகையைத் திட்டமிடு',
    'Schedule': 'திட்டமிடல்',
    'Not recorded': 'பதிவாகவில்லை',
    'Return to sign in': 'உள்நுழைவுக்குத் திரும்பு',
    'CRM server address': 'CRM இணைய முகவரி',
    'Send announcement to all employees':
        'அனைத்து பணியாளர்களுக்கும் அறிவிப்பு அனுப்பு',
  };
}

class CrmText extends StatelessWidget {
  const CrmText(
    this.data, {
    super.key,
    this.style,
    this.textAlign,
    this.maxLines,
    this.overflow,
    this.softWrap,
    this.textScaler,
    this.semanticsLabel,
  });
  final String data;
  final TextStyle? style;
  final TextAlign? textAlign;
  final int? maxLines;
  final TextOverflow? overflow;
  final bool? softWrap;
  final TextScaler? textScaler;
  final String? semanticsLabel;
  @override
  Widget build(BuildContext context) => ValueListenableBuilder<Locale>(
    valueListenable: AppLanguage.locale,
    builder: (context, locale, _) => Text(
      AppLanguage.translate(data),
      style: style,
      textAlign: textAlign,
      maxLines: maxLines,
      overflow: overflow,
      softWrap: softWrap,
      textScaler: textScaler,
      semanticsLabel: semanticsLabel,
    ),
  );
}
