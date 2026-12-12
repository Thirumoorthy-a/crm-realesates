import 'package:freezed_annotation/freezed_annotation.dart';
part 'lead_record.freezed.dart';
part 'lead_record.g.dart';

@freezed
abstract class LeadRecord with _$LeadRecord {
  const factory LeadRecord({
    required int id,
    @Default('') String name,
    @Default('') String phone,
    @Default('New') String status,
    @Default('WARM') String temperature,
    @JsonKey(name: 'updated_at') String? updatedAt,
  }) = _LeadRecord;
  factory LeadRecord.fromJson(Map<String, dynamic> json) =>
      _$LeadRecordFromJson(json);
}
