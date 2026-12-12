// GENERATED CODE - DO NOT MODIFY BY HAND
// coverage:ignore-file
// ignore_for_file: type=lint
// ignore_for_file: unused_element, deprecated_member_use, deprecated_member_use_from_same_package, use_function_type_syntax_for_parameters, unnecessary_const, avoid_init_to_null, invalid_override_different_default_values_named, prefer_expression_function_bodies, annotate_overrides, invalid_annotation_target, unnecessary_question_mark

part of 'lead_record.dart';

// **************************************************************************
// FreezedGenerator
// **************************************************************************

// dart format off
T _$identity<T>(T value) => value;

/// @nodoc
mixin _$LeadRecord {

 int get id; String get name; String get phone; String get status; String get temperature;@JsonKey(name: 'updated_at') String? get updatedAt;
/// Create a copy of LeadRecord
/// with the given fields replaced by the non-null parameter values.
@JsonKey(includeFromJson: false, includeToJson: false)
@pragma('vm:prefer-inline')
$LeadRecordCopyWith<LeadRecord> get copyWith => _$LeadRecordCopyWithImpl<LeadRecord>(this as LeadRecord, _$identity);

  /// Serializes this LeadRecord to a JSON map.
  Map<String, dynamic> toJson();


@override
bool operator ==(Object other) {
  return identical(this, other) || (other.runtimeType == runtimeType&&other is LeadRecord&&(identical(other.id, id) || other.id == id)&&(identical(other.name, name) || other.name == name)&&(identical(other.phone, phone) || other.phone == phone)&&(identical(other.status, status) || other.status == status)&&(identical(other.temperature, temperature) || other.temperature == temperature)&&(identical(other.updatedAt, updatedAt) || other.updatedAt == updatedAt));
}

@JsonKey(includeFromJson: false, includeToJson: false)
@override
int get hashCode => Object.hash(runtimeType,id,name,phone,status,temperature,updatedAt);

@override
String toString() {
  return 'LeadRecord(id: $id, name: $name, phone: $phone, status: $status, temperature: $temperature, updatedAt: $updatedAt)';
}


}

/// @nodoc
abstract mixin class $LeadRecordCopyWith<$Res>  {
  factory $LeadRecordCopyWith(LeadRecord value, $Res Function(LeadRecord) _then) = _$LeadRecordCopyWithImpl;
@useResult
$Res call({
 int id, String name, String phone, String status, String temperature,@JsonKey(name: 'updated_at') String? updatedAt
});




}
/// @nodoc
class _$LeadRecordCopyWithImpl<$Res>
    implements $LeadRecordCopyWith<$Res> {
  _$LeadRecordCopyWithImpl(this._self, this._then);

  final LeadRecord _self;
  final $Res Function(LeadRecord) _then;

/// Create a copy of LeadRecord
/// with the given fields replaced by the non-null parameter values.
@pragma('vm:prefer-inline') @override $Res call({Object? id = null,Object? name = null,Object? phone = null,Object? status = null,Object? temperature = null,Object? updatedAt = freezed,}) {
  return _then(_self.copyWith(
id: null == id ? _self.id : id // ignore: cast_nullable_to_non_nullable
as int,name: null == name ? _self.name : name // ignore: cast_nullable_to_non_nullable
as String,phone: null == phone ? _self.phone : phone // ignore: cast_nullable_to_non_nullable
as String,status: null == status ? _self.status : status // ignore: cast_nullable_to_non_nullable
as String,temperature: null == temperature ? _self.temperature : temperature // ignore: cast_nullable_to_non_nullable
as String,updatedAt: freezed == updatedAt ? _self.updatedAt : updatedAt // ignore: cast_nullable_to_non_nullable
as String?,
  ));
}

}


/// Adds pattern-matching-related methods to [LeadRecord].
extension LeadRecordPatterns on LeadRecord {
/// A variant of `map` that fallback to returning `orElse`.
///
/// It is equivalent to doing:
/// ```dart
/// switch (sealedClass) {
///   case final Subclass value:
///     return ...;
///   case _:
///     return orElse();
/// }
/// ```

@optionalTypeArgs TResult maybeMap<TResult extends Object?>(TResult Function( _LeadRecord value)?  $default,{required TResult orElse(),}){
final _that = this;
switch (_that) {
case _LeadRecord() when $default != null:
return $default(_that);case _:
  return orElse();

}
}
/// A `switch`-like method, using callbacks.
///
/// Callbacks receives the raw object, upcasted.
/// It is equivalent to doing:
/// ```dart
/// switch (sealedClass) {
///   case final Subclass value:
///     return ...;
///   case final Subclass2 value:
///     return ...;
/// }
/// ```

@optionalTypeArgs TResult map<TResult extends Object?>(TResult Function( _LeadRecord value)  $default,){
final _that = this;
switch (_that) {
case _LeadRecord():
return $default(_that);case _:
  throw StateError('Unexpected subclass');

}
}
/// A variant of `map` that fallback to returning `null`.
///
/// It is equivalent to doing:
/// ```dart
/// switch (sealedClass) {
///   case final Subclass value:
///     return ...;
///   case _:
///     return null;
/// }
/// ```

@optionalTypeArgs TResult? mapOrNull<TResult extends Object?>(TResult? Function( _LeadRecord value)?  $default,){
final _that = this;
switch (_that) {
case _LeadRecord() when $default != null:
return $default(_that);case _:
  return null;

}
}
/// A variant of `when` that fallback to an `orElse` callback.
///
/// It is equivalent to doing:
/// ```dart
/// switch (sealedClass) {
///   case Subclass(:final field):
///     return ...;
///   case _:
///     return orElse();
/// }
/// ```

@optionalTypeArgs TResult maybeWhen<TResult extends Object?>(TResult Function( int id,  String name,  String phone,  String status,  String temperature, @JsonKey(name: 'updated_at')  String? updatedAt)?  $default,{required TResult orElse(),}) {final _that = this;
switch (_that) {
case _LeadRecord() when $default != null:
return $default(_that.id,_that.name,_that.phone,_that.status,_that.temperature,_that.updatedAt);case _:
  return orElse();

}
}
/// A `switch`-like method, using callbacks.
///
/// As opposed to `map`, this offers destructuring.
/// It is equivalent to doing:
/// ```dart
/// switch (sealedClass) {
///   case Subclass(:final field):
///     return ...;
///   case Subclass2(:final field2):
///     return ...;
/// }
/// ```

@optionalTypeArgs TResult when<TResult extends Object?>(TResult Function( int id,  String name,  String phone,  String status,  String temperature, @JsonKey(name: 'updated_at')  String? updatedAt)  $default,) {final _that = this;
switch (_that) {
case _LeadRecord():
return $default(_that.id,_that.name,_that.phone,_that.status,_that.temperature,_that.updatedAt);case _:
  throw StateError('Unexpected subclass');

}
}
/// A variant of `when` that fallback to returning `null`
///
/// It is equivalent to doing:
/// ```dart
/// switch (sealedClass) {
///   case Subclass(:final field):
///     return ...;
///   case _:
///     return null;
/// }
/// ```

@optionalTypeArgs TResult? whenOrNull<TResult extends Object?>(TResult? Function( int id,  String name,  String phone,  String status,  String temperature, @JsonKey(name: 'updated_at')  String? updatedAt)?  $default,) {final _that = this;
switch (_that) {
case _LeadRecord() when $default != null:
return $default(_that.id,_that.name,_that.phone,_that.status,_that.temperature,_that.updatedAt);case _:
  return null;

}
}

}

/// @nodoc
@JsonSerializable()

class _LeadRecord implements LeadRecord {
  const _LeadRecord({required this.id, this.name = '', this.phone = '', this.status = 'New', this.temperature = 'WARM', @JsonKey(name: 'updated_at') this.updatedAt});
  factory _LeadRecord.fromJson(Map<String, dynamic> json) => _$LeadRecordFromJson(json);

@override final  int id;
@override@JsonKey() final  String name;
@override@JsonKey() final  String phone;
@override@JsonKey() final  String status;
@override@JsonKey() final  String temperature;
@override@JsonKey(name: 'updated_at') final  String? updatedAt;

/// Create a copy of LeadRecord
/// with the given fields replaced by the non-null parameter values.
@override @JsonKey(includeFromJson: false, includeToJson: false)
@pragma('vm:prefer-inline')
_$LeadRecordCopyWith<_LeadRecord> get copyWith => __$LeadRecordCopyWithImpl<_LeadRecord>(this, _$identity);

@override
Map<String, dynamic> toJson() {
  return _$LeadRecordToJson(this, );
}

@override
bool operator ==(Object other) {
  return identical(this, other) || (other.runtimeType == runtimeType&&other is _LeadRecord&&(identical(other.id, id) || other.id == id)&&(identical(other.name, name) || other.name == name)&&(identical(other.phone, phone) || other.phone == phone)&&(identical(other.status, status) || other.status == status)&&(identical(other.temperature, temperature) || other.temperature == temperature)&&(identical(other.updatedAt, updatedAt) || other.updatedAt == updatedAt));
}

@JsonKey(includeFromJson: false, includeToJson: false)
@override
int get hashCode => Object.hash(runtimeType,id,name,phone,status,temperature,updatedAt);

@override
String toString() {
  return 'LeadRecord(id: $id, name: $name, phone: $phone, status: $status, temperature: $temperature, updatedAt: $updatedAt)';
}


}

/// @nodoc
abstract mixin class _$LeadRecordCopyWith<$Res> implements $LeadRecordCopyWith<$Res> {
  factory _$LeadRecordCopyWith(_LeadRecord value, $Res Function(_LeadRecord) _then) = __$LeadRecordCopyWithImpl;
@override @useResult
$Res call({
 int id, String name, String phone, String status, String temperature,@JsonKey(name: 'updated_at') String? updatedAt
});




}
/// @nodoc
class __$LeadRecordCopyWithImpl<$Res>
    implements _$LeadRecordCopyWith<$Res> {
  __$LeadRecordCopyWithImpl(this._self, this._then);

  final _LeadRecord _self;
  final $Res Function(_LeadRecord) _then;

/// Create a copy of LeadRecord
/// with the given fields replaced by the non-null parameter values.
@override @pragma('vm:prefer-inline') $Res call({Object? id = null,Object? name = null,Object? phone = null,Object? status = null,Object? temperature = null,Object? updatedAt = freezed,}) {
  return _then(_LeadRecord(
id: null == id ? _self.id : id // ignore: cast_nullable_to_non_nullable
as int,name: null == name ? _self.name : name // ignore: cast_nullable_to_non_nullable
as String,phone: null == phone ? _self.phone : phone // ignore: cast_nullable_to_non_nullable
as String,status: null == status ? _self.status : status // ignore: cast_nullable_to_non_nullable
as String,temperature: null == temperature ? _self.temperature : temperature // ignore: cast_nullable_to_non_nullable
as String,updatedAt: freezed == updatedAt ? _self.updatedAt : updatedAt // ignore: cast_nullable_to_non_nullable
as String?,
  ));
}


}

// dart format on
