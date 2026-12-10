import { Ionicons } from '@expo/vector-icons';
import { Stack, useLocalSearchParams } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { ActionSheetIOS, Alert, FlatList, KeyboardAvoidingView, Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Loading, LoadError, useLoad } from '../../components/kit';
import { blockThread, reportThread, sendMessage, thread, type Message } from '../../lib/account';
import { timeAgo } from '../../lib/api';
import { useStore } from '../../lib/store';
import { colors } from '../../lib/theme';

export default function Conversation() {
  const site = useStore((s) => s.site)!;
  const id = String(useLocalSearchParams<{ id: string }>().id);
  const { data, error, loading, reload, setData } = useLoad(() => thread(site, id), [site, id]);
  const [text, setText] = useState('');
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const list = useRef<FlatList<Message>>(null);

  // Check for new replies every 20 seconds while the chat is open.
  useEffect(() => {
    const t = setInterval(() => thread(site, id).then(setData).catch(() => {}), 20000);
    return () => clearInterval(t);
  }, [site, id]); // eslint-disable-line react-hooks/exhaustive-deps

  if (!data) return loading ? <Loading /> : <LoadError text={error} retry={reload} />;
  const blocked = !!data.thread.blocked;

  const report = () => {
    const reasons = ['Spam or scam', 'Harassment or abuse', 'Inappropriate content', 'Something else'];
    const go = async (reason: string) => {
      try {
        const r = await reportThread(site, id, reason);
        Alert.alert('Reported', r.message);
      } catch (e: any) {
        Alert.alert('Could not report', e.message);
      }
    };
    if (Platform.OS === 'ios')
      ActionSheetIOS.showActionSheetWithOptions({ title: 'Report this conversation', message: 'Our team reviews reports within 24 hours.', options: [...reasons, 'Cancel'], cancelButtonIndex: reasons.length }, (i) => i < reasons.length && go(reasons[i]));
    else Alert.alert('Report this conversation', 'Why are you reporting it?', [...reasons.map((r) => ({ text: r, onPress: () => go(r) })), { text: 'Cancel', style: 'cancel' as const }]);
  };

  const toggleBlock = () => {
    const on = !blocked;
    const run = async () => {
      try {
        const r = await blockThread(site, id, on);
        setData({ ...data, thread: { ...data.thread, blocked: r.blocked } });
        Alert.alert(on ? 'Blocked' : 'Unblocked', r.message);
      } catch (e: any) {
        Alert.alert('Could not update', e.message);
      }
    };
    if (!on) return run();
    Alert.alert(`Block ${data.thread.with}?`, 'They will not be able to message you, and this conversation will leave your Messages list.', [
      { text: 'Cancel', style: 'cancel' },
      { text: 'Block', style: 'destructive', onPress: run },
    ]);
  };

  const menu = () => {
    const opts = ['Report conversation', blocked ? 'Unblock' : 'Block', 'Cancel'];
    const pick = (i: number) => (i === 0 ? report() : i === 1 ? toggleBlock() : undefined);
    if (Platform.OS === 'ios') ActionSheetIOS.showActionSheetWithOptions({ options: opts, cancelButtonIndex: 2, destructiveButtonIndex: 1 }, pick);
    else Alert.alert(data.thread.with, undefined, [{ text: opts[0], onPress: () => pick(0) }, { text: opts[1], onPress: () => pick(1) }, { text: 'Cancel', style: 'cancel' }]);
  };

  const send = async () => {
    const t = text.trim();
    if (!t) return;
    setBusy(true);
    setErr('');
    try {
      const m = await sendMessage(site, id, t);
      setData({ ...data, messages: [...data.messages, m] });
      setText('');
      setTimeout(() => list.current?.scrollToEnd({ animated: true }), 100);
    } catch (e: any) {
      setErr(e.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90}>
      <Stack.Screen
        options={{
          title: data.thread.with,
          headerRight: () => (
            <Pressable onPress={menu} hitSlop={10} accessibilityLabel="Report or block">
              <Ionicons name="ellipsis-horizontal-circle" size={24} color={colors.brand} />
            </Pressable>
          ),
        }}
      />
      {!!data.thread.job && <Text style={st.job}>About: {data.thread.job}</Text>}
      <FlatList contentInsetAdjustmentBehavior="automatic"
        ref={list}
        data={data.messages}
        keyExtractor={(m) => String(m.id)}
        contentContainerStyle={{ padding: 14 }}
        onContentSizeChange={() => list.current?.scrollToEnd({ animated: false })}
        renderItem={({ item }) => (
          <View style={[st.bubble, item.mine ? st.mine : st.theirs]}>
            <Text style={[st.text, item.mine && { color: '#fff' }]}>{item.text}</Text>
            <Text style={[st.time, item.mine && { color: '#D1FADF' }]}>{timeAgo(item.time)}</Text>
          </View>
        )}
      />
      {!!err && <Text style={st.err}>{err}</Text>}
      {blocked ? (
        <SafeAreaView edges={['bottom']} style={st.blockedBar}>
          <Text style={st.blockedText}>You blocked {data.thread.with}. They cannot message you.</Text>
          <Pressable onPress={toggleBlock} hitSlop={8}>
            <Text style={st.unblock}>Unblock</Text>
          </Pressable>
        </SafeAreaView>
      ) : (
      <SafeAreaView edges={['bottom']} style={st.bar}>
        <TextInput value={text} onChangeText={setText} placeholder="Write a message" placeholderTextColor="#98A2B3" style={st.input} multiline />
        <Pressable onPress={send} disabled={busy || !text.trim()} style={[st.send, (busy || !text.trim()) && { opacity: 0.5 }]} accessibilityLabel="Send">
          <Ionicons name="send" size={20} color="#fff" />
        </Pressable>
      </SafeAreaView>
      )}
    </KeyboardAvoidingView>
  );
}

const st = StyleSheet.create({
  job: { backgroundColor: '#fff', padding: 10, paddingHorizontal: 16, color: colors.brand, fontWeight: '600', borderBottomWidth: 1, borderBottomColor: colors.line },
  bubble: { maxWidth: '82%', borderRadius: 14, padding: 10, marginBottom: 8 },
  mine: { alignSelf: 'flex-end', backgroundColor: colors.brand },
  theirs: { alignSelf: 'flex-start', backgroundColor: '#fff', borderWidth: 1, borderColor: colors.line },
  text: { fontSize: 15, color: colors.ink, lineHeight: 21 },
  time: { fontSize: 11, color: colors.muted, marginTop: 4 },
  bar: { flexDirection: 'row', alignItems: 'flex-end', gap: 8, padding: 10, backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: colors.line },
  input: { flex: 1, maxHeight: 120, borderWidth: 1, borderColor: colors.line, borderRadius: 20, paddingHorizontal: 14, paddingVertical: 9, fontSize: 15, color: colors.ink },
  send: { width: 42, height: 42, borderRadius: 21, backgroundColor: colors.brand, alignItems: 'center', justifyContent: 'center' },
  err: { color: colors.danger, paddingHorizontal: 16, paddingBottom: 6 },
  blockedBar: { padding: 14, backgroundColor: '#fff', borderTopWidth: 1, borderTopColor: colors.line, alignItems: 'center', gap: 6 },
  blockedText: { color: colors.muted, fontSize: 14, textAlign: 'center' },
  unblock: { color: colors.brand, fontWeight: '700', fontSize: 15 },
});
