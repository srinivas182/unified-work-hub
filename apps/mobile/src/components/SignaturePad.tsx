import { useRef } from 'react';
import { type GestureResponderEvent, Pressable, StyleSheet, Text, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';

const W = 300;
const H = 120;

/**
 * The receiver signs with a finger (Sprint 28B). The signature is kept as
 * plain path data (M/L and numbers only), scaled to 300 × 120, which is all
 * the server accepts.
 */
export function SignaturePad({
  value,
  onChange,
  color = '#0f172a',
  label = 'Signature box: the receiver signs here with a finger',
}: {
  value: string;
  onChange: (path: string) => void;
  color?: string;
  label?: string;
}) {
  const size = useRef({ w: W, h: H });
  const point = (e: GestureResponderEvent) =>
    `${Math.round((e.nativeEvent.locationX / size.current.w) * W)} ${Math.round((e.nativeEvent.locationY / size.current.h) * H)}`;
  return (
    <View style={{ gap: 6 }}>
      <View
        accessible
        accessibilityLabel={label}
        onLayout={(e) => {
          size.current = { w: e.nativeEvent.layout.width, h: e.nativeEvent.layout.height };
        }}
        onStartShouldSetResponder={() => true}
        onMoveShouldSetResponder={() => true}
        onResponderGrant={(e) => onChange(`${value} M${point(e)}`.trim())}
        onResponderMove={(e) => onChange(`${value} L${point(e)}`)}
        style={css.box}
      >
        <Svg width="100%" height="100%" viewBox={`0 0 ${W} ${H}`}>
          {value ? (
            <Path
              d={value}
              stroke={color}
              strokeWidth={2.5}
              fill="none"
              strokeLinecap="round"
              strokeLinejoin="round"
            />
          ) : null}
        </Svg>
        {!value ? <Text style={css.hint}>Sign here</Text> : null}
      </View>
      {value ? (
        <Pressable accessibilityRole="button" onPress={() => onChange('')}>
          <Text style={{ color: '#0f766e', fontWeight: '600' }}>Clear and sign again</Text>
        </Pressable>
      ) : null}
    </View>
  );
}

const css = StyleSheet.create({
  box: {
    height: 140,
    borderWidth: 1.5,
    borderStyle: 'dashed',
    borderColor: '#94a3b8',
    borderRadius: 12,
    backgroundColor: '#fff',
    overflow: 'hidden',
  },
  hint: { position: 'absolute', alignSelf: 'center', top: 56, color: '#94a3b8' },
});
