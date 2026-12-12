// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'lead_record.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

_LeadRecord _$LeadRecordFromJson(Map<String, dynamic> json) => _LeadRecord(
  id: (json['id'] as num).toInt(),
  name: json['name'] as String? ?? '',
  phone: json['phone'] as String? ?? '',
  status: json['status'] as String? ?? 'New',
  temperature: json['temperature'] as String? ?? 'WARM',
  updatedAt: json['updated_at'] as String?,
);

Map<String, dynamic> _$LeadRecordToJson(_LeadRecord instance) =>
    <String, dynamic>{
      'id': instance.id,
      'name': instance.name,
      'phone': instance.phone,
      'status': instance.status,
      'temperature': instance.temperature,
      'updated_at': instance.updatedAt,
    };
